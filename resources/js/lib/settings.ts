import { request } from './api/client';

export interface StoreSettings {
  // General Store Info
  storeName: string;
  phone: string;
  email: string;
  address: string;
  businessHours: string;
  socialFacebook: string;
  socialYoutube: string;
  socialZalo: string;

  // Shipping & Logistics
  shippingFee: number;
  freeShippingThreshold: number;
  ghnShopId: string;
  ghnDefaultWardCode: string;

  // Payment & Banking
  bankId: string;
  bankName: string;
  bankFullName: string;
  bankAccountNumber: string;
  bankAccountName: string;
  isCodEnabled: boolean;
  isVietQrEnabled: boolean;
  isMomoEnabled: boolean;
  momoEnvironment: 'sandbox' | 'production';

  // Policies
  returnPolicy: string;

  // System & Operations
  maintenanceMode: boolean;
}

export const DEFAULT_SETTINGS: StoreSettings = {
  storeName: 'CameraHub Vietnam',
  phone: '1900 6868',
  email: 'support@camerahub.vn',
  address: '123 Nguyễn Huệ, Bến Nghé, Quận 1, TP. Hồ Chí Minh',
  businessHours: '08:30 - 21:30 (Thứ 2 - Chủ Nhật)',
  socialFacebook: 'https://facebook.com/camerahub.vn',
  socialYoutube: 'https://youtube.com/@camerahub',
  socialZalo: 'https://zalo.me/0909123456',

  shippingFee: 30000,
  freeShippingThreshold: 1000000,
  ghnShopId: '',
  ghnDefaultWardCode: '',

  bankId: 'VCB',
  bankName: 'Vietcombank',
  bankFullName: 'Ngân hàng TMCP Ngoại Thương Việt Nam (VCB)',
  bankAccountNumber: '88888888',
  bankAccountName: 'NGUYEN MANH TIEN',
  isCodEnabled: true,
  isVietQrEnabled: true,
  isMomoEnabled: true,
  momoEnvironment: 'sandbox',

  returnPolicy: 'Bảo hành chính hãng 24 tháng, 1 đổi 1 trong 30 ngày đối với lỗi kỹ thuật từ nhà sản xuất.',

  maintenanceMode: false,
};

function normalizeSettings(raw: Partial<StoreSettings> | null | undefined): StoreSettings {
  const parsed = raw || {};
  const rawThreshold = Number(parsed.freeShippingThreshold);
  const normalizedThreshold =
    !Number.isFinite(rawThreshold) || rawThreshold <= 0 || rawThreshold === 5000000
      ? DEFAULT_SETTINGS.freeShippingThreshold
      : rawThreshold;
  const rawFee = Number(parsed.shippingFee);
  const normalizedFee =
    Number.isFinite(rawFee) && rawFee >= 0 ? rawFee : DEFAULT_SETTINGS.shippingFee;

  return {
    ...DEFAULT_SETTINGS,
    ...parsed,
    shippingFee: normalizedFee,
    freeShippingThreshold: normalizedThreshold,
    isCodEnabled: parsed.isCodEnabled !== undefined ? Boolean(parsed.isCodEnabled) : DEFAULT_SETTINGS.isCodEnabled,
    isVietQrEnabled: parsed.isVietQrEnabled !== undefined ? Boolean(parsed.isVietQrEnabled) : DEFAULT_SETTINGS.isVietQrEnabled,
    isMomoEnabled: parsed.isMomoEnabled !== undefined ? Boolean(parsed.isMomoEnabled) : DEFAULT_SETTINGS.isMomoEnabled,
    maintenanceMode: parsed.maintenanceMode !== undefined ? Boolean(parsed.maintenanceMode) : DEFAULT_SETTINGS.maintenanceMode,
  };
}

export function getStoreSettings(): StoreSettings {
  try {
    const data = localStorage.getItem('camerahub_store_settings');
    if (data) {
      return normalizeSettings(JSON.parse(data));
    }
  } catch (e) {
    console.error('Failed to load store settings:', e);
  }
  return DEFAULT_SETTINGS;
}

export function saveStoreSettings(settings: Partial<StoreSettings>): StoreSettings {
  const current = getStoreSettings();
  const updated = normalizeSettings({ ...current, ...settings });
  try {
    localStorage.setItem('camerahub_store_settings', JSON.stringify(updated));
    window.dispatchEvent(new Event('store_settings_updated'));
  } catch (e) {
    console.error('Failed to save store settings:', e);
  }
  return updated;
}

/**
 * Tải cấu hình cửa hàng từ MySQL (GET /api/v1/settings) và đồng bộ xuống cache localStorage
 */
export async function syncStoreSettingsFromServer(): Promise<StoreSettings> {
  try {
    const serverData = await request<Partial<StoreSettings>>('/settings');
    if (serverData && typeof serverData === 'object') {
      return saveStoreSettings(serverData);
    }
  } catch (e) {
    console.warn('Could not sync store settings from server, using cached/default settings:', e);
  }
  return getStoreSettings();
}

/**
 * Lưu cấu hình cửa hàng xuống MySQL qua Admin API (PUT /api/v1/admin/settings)
 */
export async function saveStoreSettingsToServer(settings: StoreSettings): Promise<StoreSettings> {
  const res = await request<{ message: string; settings: Partial<StoreSettings> }>('/admin/settings', {
    method: 'PUT',
    body: JSON.stringify(settings),
  });
  return saveStoreSettings(res?.settings || settings);
}

export function resetStoreSettings(): StoreSettings {
  try {
    localStorage.removeItem('camerahub_store_settings');
    window.dispatchEvent(new Event('store_settings_updated'));
  } catch (e) {
    console.error('Failed to reset store settings:', e);
  }
  return DEFAULT_SETTINGS;
}
