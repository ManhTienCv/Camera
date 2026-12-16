import { getStoreSettings } from '../lib/settings';

export interface ShippingCarrier {
  id: string;
  name: string;
  code: string;
  tagline: string;
  baseFee: number;
  estimatedTime: string;
  isExpress?: boolean;
  logoColor: string;
  badgeText?: string;
}

export const AVAILABLE_CARRIERS: ShippingCarrier[] = [
  {
    id: 'ghn',
    name: 'Giao Hàng Nhanh (GHN Express)',
    code: 'GHN',
    tagline: 'Giao nhanh toàn quốc • Đóng hộp chống sốc chuyên dụng máy ảnh • Bảo hiểm 100% bưu kiện',
    baseFee: 30000,
    estimatedTime: '1 - 3 ngày',
    logoColor: 'from-orange-500 to-amber-600',
    badgeText: '1 - 3 ngày',
  },
];

export const FREE_SHIPPING_THRESHOLD = 1000000; // 1,000,000 VND
export const STANDARD_SHIPPING_FEE = 30000; // 30,000 VND

export interface ShippingCalculationParams {
  carrierId: string;
  subtotal: number;
  province?: string;
  weightGram?: number;
}

export function calculateShippingFee(params: ShippingCalculationParams): {
  fee: number;
  originalFee: number;
  isFree: boolean;
  threshold: number;
  remainingForFree: number;
  carrier: ShippingCarrier;
} {
  const carrier =
    AVAILABLE_CARRIERS.find((c) => c.id === params.carrierId) || AVAILABLE_CARRIERS[0];
  const settings = getStoreSettings();
  // Đồng bộ quy tắc Freeship từ cài đặt cửa hàng (MySQL store_settings, mặc định 1.000.000đ, phí chuẩn 30.000đ)
  const threshold =
    typeof settings.freeShippingThreshold === 'number' && settings.freeShippingThreshold > 0
      ? settings.freeShippingThreshold
      : FREE_SHIPPING_THRESHOLD;
  const originalFee =
    typeof settings.shippingFee === 'number' && settings.shippingFee >= 0
      ? settings.shippingFee
      : STANDARD_SHIPPING_FEE;

  // Freeship for orders >= 1,000,000 VND
  const isEligibleForFree = params.subtotal >= threshold;
  const fee = isEligibleForFree ? 0 : originalFee;
  const remainingForFree = Math.max(0, threshold - params.subtotal);

  return {
    fee,
    originalFee,
    isFree: isEligibleForFree,
    threshold,
    remainingForFree,
    carrier,
  };
}

export interface TrackingStep {
  title: string;
  description: string;
  time: string;
  completed: boolean;
  current?: boolean;
}
