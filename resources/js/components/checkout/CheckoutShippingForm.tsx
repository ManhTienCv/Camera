import React from 'react';
import { MapPin, Navigation, Truck } from 'lucide-react';
import type { Address } from '../../types';
import { formatCurrency } from '../../lib/utils';
import {
  AVAILABLE_CARRIERS,
  calculateShippingFee,
} from '../../services/shipping.service';
import type {
  CheckoutFormState,
  GhnDistrictOption,
  GhnProvinceOption,
  GhnWardOption,
  ShippingCalculationResult,
} from '../../hooks/useCheckoutShipping';

interface CheckoutShippingFormProps {
  form: CheckoutFormState;
  onChangeForm: React.Dispatch<React.SetStateAction<CheckoutFormState>>;
  savedAddresses: Address[];
  selectedAddressId: string | null;
  onSelectSavedAddress: (addr: Address) => void;
  onOpenMap: () => void;
  ghnProvinces: GhnProvinceOption[];
  ghnDistricts: GhnDistrictOption[];
  ghnWards: GhnWardOption[];
  selectedProvinceId: number | '';
  selectedDistrictId: number | '';
  selectedWardCode: string;
  loadingGhnDistricts: boolean;
  loadingGhnWards: boolean;
  onSelectGhnProvince: (provinceIdStr: string) => void;
  onSelectGhnDistrict: (districtIdStr: string) => void;
  onSelectGhnWard: (wardCode: string) => void;
  subtotal: number;
  shippingCalculation: ShippingCalculationResult;
}

export const CheckoutShippingForm: React.FC<CheckoutShippingFormProps> = ({
  form,
  onChangeForm,
  savedAddresses,
  selectedAddressId,
  onSelectSavedAddress,
  onOpenMap,
  ghnProvinces,
  ghnDistricts,
  ghnWards,
  selectedProvinceId,
  selectedDistrictId,
  selectedWardCode,
  loadingGhnDistricts,
  loadingGhnWards,
  onSelectGhnProvince,
  onSelectGhnDistrict,
  onSelectGhnWard,
  subtotal,
  shippingCalculation,
}) => {
  return (
    <>
      {/* 1. Saved Addresses Selection */}
      {savedAddresses.length > 0 && (
        <div className="card p-4 sm:p-6 space-y-3 min-w-0">
          <h2 className="font-display font-semibold text-lg text-ink-800 flex items-center gap-2">
            <MapPin size={18} className="text-accent-500 shrink-0" />
            <span>Sổ địa chỉ đã lưu của bạn</span>
          </h2>
          <div className="grid grid-cols-1 sm:grid-cols-2 gap-3 min-w-0">
            {savedAddresses.map((addr) => (
              <div
                key={addr.id}
                onClick={() => onSelectSavedAddress(addr)}
                className={`p-3.5 rounded-2xl border-2 cursor-pointer transition-all min-w-0 overflow-hidden ${
                  selectedAddressId === addr.id
                    ? 'border-accent-500 bg-accent-50/40 dark:bg-accent-500/10 shadow-2xs'
                    : 'border-cream-200 dark:border-ink-700 hover:border-cream-300 dark:hover:border-ink-600 bg-white dark:bg-ink-800'
                }`}
              >
                <div className="flex items-center justify-between mb-1">
                  <span className="px-2 py-0.5 bg-cream-100 dark:bg-ink-700 text-ink-800 dark:text-cream-200 rounded-md text-[11px] font-bold">
                    {addr.label || 'Nhà riêng'}
                  </span>
                  {addr.isDefault && (
                    <span className="text-[10px] font-bold text-accent-600 dark:text-accent-400 bg-accent-50 dark:bg-accent-950/60 border border-accent-200 dark:border-accent-800 px-2 py-0.5 rounded-full">
                      Mặc định
                    </span>
                  )}
                </div>
                <p className="text-xs font-bold text-ink-900 truncate">
                  {addr.recipientName} - {addr.phone}
                </p>
                <p className="text-xs text-ink-500 truncate mt-0.5">
                  {addr.address}, {addr.city}
                </p>
              </div>
            ))}
          </div>
        </div>
      )}

      {/* 2. Shipping Info with Interactive Map trigger */}
      <div className="card p-4 sm:p-6 space-y-4 min-w-0">
        <div className="flex flex-wrap items-center justify-between gap-2">
          <h2 className="font-display font-semibold text-lg text-ink-800">Thông tin giao hàng</h2>
          <button
            type="button"
            onClick={onOpenMap}
            className="inline-flex items-center gap-1.5 px-3.5 py-1.5 bg-accent-50 text-accent-700 border border-accent-200 rounded-full text-xs font-bold hover:bg-accent-100 transition-colors cursor-pointer shadow-2xs shrink-0"
          >
            <Navigation size={13} className="text-accent-500" />
            <span>Chọn trên Bản Đồ</span>
          </button>
        </div>

        {/* Smart Map Banner Card */}
        <div className="p-3.5 sm:p-4 bg-accent-50/60 border border-accent-200/80 rounded-2xl flex flex-wrap items-center justify-between gap-3 shadow-2xs min-w-0">
          <div className="flex items-start gap-3 min-w-0">
            <div className="min-w-0">
              <h4 className="text-sm text-ink-900 dark:text-cream-50">Chọn vị trí trực tiếp qua Bản đồ</h4>
            </div>
          </div>
          <button
            type="button"
            onClick={onOpenMap}
            className="flex items-center gap-1.5 px-4 py-2 bg-accent-500 hover:bg-accent-600 text-white rounded-full text-xs font-bold shrink-0 transition-all cursor-pointer shadow-xs active:scale-95"
          >
            <MapPin size={13} />
            <span>Mở Bản Đồ</span>
          </button>
        </div>

        {/* Form Inputs */}
        <div className="grid grid-cols-1 sm:grid-cols-2 gap-4 pt-1 min-w-0">
          <div className="sm:col-span-2">
            <label className="block text-xs font-bold text-ink-700 mb-1">
              Họ và tên người nhận <span className="text-rose-500">*</span>
            </label>
            <input
              type="text"
              required
              value={form.name}
              onChange={(e) => onChangeForm((prev) => ({ ...prev, name: e.target.value }))}
              className="input-field"
              placeholder="Ví dụ: Nguyễn Văn Phục"
            />
          </div>

          <div>
            <label className="block text-xs font-bold text-ink-700 mb-1">
              Email thông báo <span className="text-rose-500">*</span>
            </label>
            <input
              type="email"
              required
              value={form.email}
              onChange={(e) => onChangeForm((prev) => ({ ...prev, email: e.target.value }))}
              className="input-field"
              placeholder="email@example.com"
            />
          </div>

          <div>
            <label className="block text-xs font-bold text-ink-700 mb-1">
              Số điện thoại nhận hàng <span className="text-rose-500">*</span>
            </label>
            <input
              type="tel"
              required
              value={form.phone}
              onChange={(e) => onChangeForm((prev) => ({ ...prev, phone: e.target.value }))}
              className="input-field"
              placeholder="0909123456"
            />
          </div>

          <div>
            <label className="block text-xs font-bold text-ink-700 mb-1">
              Tỉnh / Thành phố <span className="text-rose-500">*</span>
            </label>
            <input
              type="text"
              required
              value={form.city}
              onChange={(e) => onChangeForm((prev) => ({ ...prev, city: e.target.value }))}
              className="input-field"
              placeholder="Ví dụ: Hà Nội hoặc TP. Hồ Chí Minh"
            />
          </div>

          {ghnProvinces.length > 0 && (
            <div className="sm:col-span-2 p-3.5 rounded-2xl bg-cream-50/80 dark:bg-ink-800/50 border border-cream-200 dark:border-ink-700 space-y-2.5 min-w-0">
              <div className="flex flex-wrap items-center justify-between gap-2">
                <span className="text-xs font-bold text-ink-700 dark:text-cream-200 flex items-center gap-1.5">
                  <Truck size={13} className="text-accent-500 shrink-0" />
                  Chọn khu vực giao hàng GHN Express (tùy chọn)
                </span>
                <span className="text-[10px] font-semibold text-ink-400">Giúp đồng bộ vận đơn chính xác</span>
              </div>
              <div className="grid grid-cols-1 sm:grid-cols-3 gap-2.5 min-w-0">
                <select
                  value={selectedProvinceId}
                  onChange={(e) => onSelectGhnProvince(e.target.value)}
                  className="input-field text-xs py-2"
                >
                  <option value="">-- Tỉnh / Thành phố --</option>
                  {ghnProvinces.map((p) => (
                    <option key={p.ProvinceID} value={p.ProvinceID}>
                      {p.ProvinceName}
                    </option>
                  ))}
                </select>
                <select
                  value={selectedDistrictId}
                  onChange={(e) => onSelectGhnDistrict(e.target.value)}
                  disabled={!selectedProvinceId || loadingGhnDistricts}
                  className="input-field text-xs py-2 disabled:opacity-50"
                >
                  <option value="">
                    {loadingGhnDistricts ? 'Đang tải quận/huyện...' : '-- Quận / Huyện --'}
                  </option>
                  {ghnDistricts.map((d) => (
                    <option key={d.DistrictID} value={d.DistrictID}>
                      {d.DistrictName}
                    </option>
                  ))}
                </select>
                <select
                  value={selectedWardCode}
                  onChange={(e) => onSelectGhnWard(e.target.value)}
                  disabled={!selectedDistrictId || loadingGhnWards}
                  className="input-field text-xs py-2 disabled:opacity-50"
                >
                  <option value="">{loadingGhnWards ? 'Đang tải phường/xã...' : '-- Phường / Xã --'}</option>
                  {ghnWards.map((w) => (
                    <option key={w.WardCode} value={w.WardCode}>
                      {w.WardName}
                    </option>
                  ))}
                </select>
              </div>
            </div>
          )}

          <div className="sm:col-span-2">
            <label className="block text-xs font-bold text-ink-700 mb-1">
              Địa chỉ chi tiết (Số nhà, tên đường, phường/xã) <span className="text-rose-500">*</span>
            </label>
            <input
              type="text"
              required
              value={form.address}
              onChange={(e) => onChangeForm((prev) => ({ ...prev, address: e.target.value }))}
              className="input-field"
              placeholder="Ví dụ: Số 10 Đường Cầu Giấy, Phường Dịch Vọng..."
            />
          </div>
        </div>
      </div>

      {/* 3. Shipping Carrier Selection (GHN Express + Freeship 1.000.000đ) */}
      <div className="card p-4 sm:p-6 space-y-4 min-w-0">
        <div className="flex flex-wrap items-center justify-between gap-2">
          <h2 className="font-display font-semibold text-lg text-ink-800 flex items-center gap-2">
            <Truck size={18} className="text-accent-500 shrink-0" />
            <span>Phương thức vận chuyển</span>
          </h2>
          {shippingCalculation.isFree ? (
            <span className="px-3 py-1 bg-emerald-50 text-emerald-700 dark:bg-emerald-950/60 dark:text-emerald-300 rounded-full text-xs font-bold border border-emerald-200 dark:border-emerald-800">
              Miễn phí vận chuyển đơn từ {formatCurrency(shippingCalculation.threshold)}
            </span>
          ) : (
            <span className="text-xs text-ink-500 dark:text-ink-400">
              Đơn từ {formatCurrency(shippingCalculation.threshold)} được Freeship (thiếu{' '}
              {formatCurrency(shippingCalculation.remainingForFree)})
            </span>
          )}
        </div>

        <div className="space-y-3">
          {AVAILABLE_CARRIERS.map((carrier) => {
            const calc = calculateShippingFee({
              carrierId: carrier.id,
              subtotal,
              province: form.city,
            });

            return (
              <div
                key={carrier.id}
                className="p-4 sm:p-5 rounded-2xl border-2 border-accent-500 bg-accent-50/30 dark:bg-accent-500/10 shadow-xs flex flex-col sm:flex-row sm:items-center justify-between gap-4 transition-all"
              >
                <div className="flex items-start gap-3.5">
                  <div className="w-11 h-11 rounded-2xl bg-orange-500 text-white flex items-center justify-center shrink-0 shadow-xs mt-0.5">
                    <Truck size={22} />
                  </div>
                  <div>
                    <div className="flex items-center gap-2 flex-wrap">
                      <p className="font-bold text-sm text-ink-900 dark:text-cream-50">{carrier.name}</p>
                      <span className="px-2.5 py-0.5 bg-orange-100 dark:bg-orange-950/80 text-orange-700 dark:text-orange-300 text-[10px] font-bold rounded-full border border-orange-200 dark:border-orange-800">
                        {carrier.estimatedTime}
                      </span>
                    </div>
                    <p className="text-xs text-ink-500 dark:text-ink-400 mt-1 flex items-center gap-2 flex-wrap">
                      <span>Giao nhanh toàn quốc</span>
                      <span>•</span>
                      <span>Đóng hộp chống sốc chuyên dụng máy ảnh</span>
                      <span>•</span>
                      <span>Bảo hiểm 100% bưu kiện</span>
                    </p>
                  </div>
                </div>

                <div className="text-left sm:text-right shrink-0 border-t sm:border-t-0 pt-2 sm:pt-0 border-cream-200 dark:border-ink-700">
                  <div className="text-[11px] text-ink-400 mb-0.5">Cước vận chuyển:</div>
                  {calc.isFree ? (
                    <div>
                      <span className="text-xs text-ink-400 line-through mr-1.5">
                        {formatCurrency(calc.originalFee)}
                      </span>
                      <span className="font-bold text-base text-accent-600 dark:text-accent-400">Miễn phí</span>
                    </div>
                  ) : (
                    <span className="font-bold text-base text-ink-900 dark:text-cream-50">
                      {formatCurrency(calc.fee)}
                    </span>
                  )}
                </div>
              </div>
            );
          })}
        </div>
      </div>
    </>
  );
};
