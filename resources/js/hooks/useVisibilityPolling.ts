import { useEffect, useRef } from 'react';

export interface UseVisibilityPollingOptions {
  intervalMs: number;
  enabled?: boolean;
  immediate?: boolean;
}

/**
 * Custom hook polling định kỳ tích hợp Page Visibility API:
 * - Lưu callback mới nhất qua useRef (tránh stale closure và không reset timer mỗi lần re-render)
 * - Chặn chồng request bằng inFlightRef khi lượt fetch trước chưa hoàn tất
 * - Tự động tạm dừng khi tab bị ẩn (document.visibilityState === 'hidden')
 * - Gọi đồng bộ 1 lần ngay khi tab hiển thị trở lại (nếu enabled === true)
 * - Dọn sạch timer và event listener khi unmount hoặc thay đổi cấu hình
 */
export function useVisibilityPolling(
  callback: () => void | Promise<void>,
  { intervalMs, enabled = true, immediate = false }: UseVisibilityPollingOptions
): void {
  const callbackRef = useRef(callback);
  const inFlightRef = useRef(false);

  callbackRef.current = callback;

  useEffect(() => {
    if (!enabled || intervalMs <= 0) {
      return;
    }

    let timerId: number | null = null;
    let isDisposed = false;

    const execute = async () => {
      if (isDisposed || inFlightRef.current) {
        return;
      }
      if (typeof document !== 'undefined' && document.visibilityState === 'hidden') {
        return;
      }

      inFlightRef.current = true;
      try {
        await callbackRef.current();
      } catch {
        // Callback tự xử lý lỗi nghiệp vụ; tránh unhandled rejection làm gián đoạn polling
      } finally {
        inFlightRef.current = false;
      }
    };

    const stopTimer = () => {
      if (timerId !== null) {
        window.clearInterval(timerId);
        timerId = null;
      }
    };

    const startTimer = () => {
      stopTimer();
      if (isDisposed) return;
      if (typeof document !== 'undefined' && document.visibilityState === 'hidden') {
        return;
      }
      timerId = window.setInterval(() => {
        void execute();
      }, intervalMs);
    };

    const handleVisibilityChange = () => {
      if (document.visibilityState === 'hidden') {
        stopTimer();
      } else {
        void execute();
        startTimer();
      }
    };

    if (immediate) {
      void execute();
    }
    startTimer();

    document.addEventListener('visibilitychange', handleVisibilityChange);

    return () => {
      isDisposed = true;
      stopTimer();
      document.removeEventListener('visibilitychange', handleVisibilityChange);
    };
  }, [enabled, intervalMs, immediate]);
}
