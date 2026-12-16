export const API_BASE = (import.meta.env.VITE_API_BASE_URL || '') + '/api/v1';

// Session ID for cart persistence
export function getSessionId(): string {
  let id = localStorage.getItem('camera_session_id');
  if (!id) {
    id = 'sess_' + Math.random().toString(36).substring(2) + Date.now().toString(36);
    localStorage.setItem('camera_session_id', id);
  }
  return id;
}

export function getAuthToken(url?: string): string | null {
  if (url && (url.startsWith('/admin') || url.includes('/admin/'))) {
    return localStorage.getItem('camera_admin_token');
  }
  return localStorage.getItem('camera_auth_token');
}

// Helper to safely serialize query parameters without passing undefined, null, or empty string
export function buildQueryString(params?: Record<string, any>): string {
  if (!params) return '';
  const cleanParams: Record<string, string> = {};
  for (const [key, val] of Object.entries(params)) {
    if (val !== undefined && val !== null && val !== '' && val !== 'undefined' && val !== 'null') {
      cleanParams[key] = String(val);
    }
  }
  const qs = new URLSearchParams(cleanParams).toString();
  return qs ? `?${qs}` : '';
}

// In-memory cache for GET requests to eliminate page switch flashing
export const apiCache = new Map<string, { data: any; timestamp: number }>();
export const CACHE_TTL = 60000; // 60 seconds

const DEFAULT_TIMEOUT_MS = 60000; // 60s chịu tải Cold-Start Render Free Tier
const SLOW_REQUEST_THRESHOLD_MS = 3500; // 3.5s phát tín hiệu máy chủ đang khởi động
const MAX_GET_RETRIES = 2;
const RETRYABLE_HTTP_STATUSES = new Set([502, 503, 504]);

let activeSlowRequests = 0;

function emitColdStartBannerState() {
  if (typeof window !== 'undefined') {
    window.dispatchEvent(
      new CustomEvent('camerahub_cold_start_status', {
        detail: { isSlow: activeSlowRequests > 0 },
      })
    );
  }
}

function sleep(ms: number) {
  return new Promise((resolve) => setTimeout(resolve, ms));
}

export async function request<T>(url: string, options: RequestInit = {}): Promise<T> {
  const method = (options.method || 'GET').toUpperCase();
  const isGet = method === 'GET';

  const isRealtime = url.includes('/chat');
  const shouldBypassCache = isRealtime || url.includes('refresh=');
  if (isGet && !shouldBypassCache && apiCache.has(url)) {
    const cached = apiCache.get(url)!;
    if (Date.now() - cached.timestamp < CACHE_TTL) {
      return cached.data as T;
    }
  }

  const token = getAuthToken(url);
  const headers: Record<string, string> = {
    'Content-Type': 'application/json',
    'Accept': 'application/json',
    'X-Session-ID': getSessionId(),
    ...(token ? { 'Authorization': `Bearer ${token}` } : {}),
    ...((options.headers as Record<string, string>) || {}),
  };

  let slowMarked = false;
  const slowTimer = setTimeout(() => {
    slowMarked = true;
    activeSlowRequests += 1;
    emitColdStartBannerState();
  }, SLOW_REQUEST_THRESHOLD_MS);

  const maxAttempts = isGet ? MAX_GET_RETRIES + 1 : 1;

  try {
    for (let attempt = 1; attempt <= maxAttempts; attempt++) {
      const controller = new AbortController();
      const timeoutId = setTimeout(() => controller.abort(), DEFAULT_TIMEOUT_MS);

      try {
        const response = await fetch(`${API_BASE}${url}`, {
          ...options,
          headers,
          signal: options.signal ?? controller.signal,
        });

        clearTimeout(timeoutId);

        // Retry GET khi backend đang khởi động hoặc gặp lỗi cổng tạm thời 502/503/504
        if (isGet && RETRYABLE_HTTP_STATUSES.has(response.status) && attempt < maxAttempts) {
          await sleep(1200 * attempt);
          continue;
        }

        if (!response.ok) {
          if (response.status === 401) {
            if (url.startsWith('/admin') || url.includes('/admin/')) {
              localStorage.removeItem('camera_admin_token');
              localStorage.removeItem('camera_admin_user');
              window.dispatchEvent(new Event('camera_admin_session_expired'));
            } else {
              localStorage.removeItem('camera_auth_token');
              localStorage.removeItem('camera_auth_user');
              window.dispatchEvent(new Event('camera_user_session_expired'));
            }
          }

          let errMsg = `API error: ${response.status} ${response.statusText}`;
          try {
            const errData = await response.json();
            if (errData.message) errMsg = errData.message;
          } catch (_) {}
          const error: any = new Error(errMsg);
          error.status = response.status;
          error.isUnauthorized = response.status === 401;
          error.isNetworkError = RETRYABLE_HTTP_STATUSES.has(response.status);
          throw error;
        }

        const data = await response.json();
        if (isGet) {
          apiCache.set(url, { data, timestamp: Date.now() });
        } else {
          // If mutating data, clear cache so fresh data is fetched
          apiCache.clear();
        }

        return data;
      } catch (err: any) {
        clearTimeout(timeoutId);

        const isAbort = err?.name === 'AbortError';
        const isFetchNetworkErr =
          err instanceof TypeError ||
          isAbort ||
          err?.isNetworkError ||
          String(err?.message || '').toLowerCase().includes('failed to fetch');

        if (isGet && isFetchNetworkErr && attempt < maxAttempts) {
          await sleep(1200 * attempt);
          continue;
        }

        if (isAbort) {
          const timeoutErr: any = new Error(
            'Máy chủ phản hồi quá lâu (quá 60 giây). Máy chủ có thể đang khởi động lại, vui lòng bấm Thử lại.'
          );
          timeoutErr.isNetworkError = true;
          timeoutErr.isTimeout = true;
          throw timeoutErr;
        }

        if (err instanceof TypeError) {
          const netErr: any = new Error(
            'Không thể kết nối tới máy chủ. Vui lòng kiểm tra đường truyền hoặc bấm Thử lại.'
          );
          netErr.isNetworkError = true;
          throw netErr;
        }

        throw err;
      }
    }

    throw new Error('Không thể kết nối tới máy chủ sau nhiều lần thử lại.');
  } finally {
    clearTimeout(slowTimer);
    if (slowMarked) {
      activeSlowRequests = Math.max(0, activeSlowRequests - 1);
      emitColdStartBannerState();
    }
  }
}
