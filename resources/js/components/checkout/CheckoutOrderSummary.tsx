import React from 'react';
import { Check, Loader2, ShieldCheck, Tag, X } from 'lucide-react';
import type { CartItem } from '../../types';
import { formatCurrency } from '../../lib/utils';
import type { ShippingCalculationResult } from '../../hooks/useCheckoutShipping';
import type { AppliedVoucher, VoucherItem } from './types';

interface CheckoutOrderSummaryProps {
  items: CartItem[];
  subtotal: number;
  shippingCalculation: ShippingCalculationResult;
  total: number;
  submitting: boolean;
  availableVouchers: VoucherItem[];
  voucherCodeInput: string;
  appliedVoucher: AppliedVoucher | null;
  voucherLoading: boolean;
  onChangeVoucherCode: (value: string) => void;
  onApplyVoucher: () => void;
  onRemoveVoucher: () => void;
  onOpenVoucherModal: () => void;
}

export const CheckoutOrderSummary: React.FC<CheckoutOrderSummaryProps> = ({
  items,
  subtotal,
  shippingCalculation,
  total,
  submitting,
  availableVouchers,
  voucherCodeInput,
  appliedVoucher,
  voucherLoading,
  onChangeVoucherCode,
  onApplyVoucher,
  onRemoveVoucher,
  onOpenVoucherModal,
}) => {
  return (
    <div className="lg:col-span-1 min-w-0">
      <div className="card p-4 sm:p-6 sticky top-24 space-y-5 min-w-0">
        <h2 className="font-display font-semibold text-lg text-ink-800">Đơn hàng của bạn</h2>

        <div className="space-y-3 max-h-64 overflow-y-auto pr-1">
          {items.map((item) => (
            <div key={item.id} className="flex gap-3 items-center min-w-0">
              <div className="w-12 h-12 rounded-xl overflow-hidden bg-cream-100 shrink-0 border border-cream-200">
                <img src={item.product?.image_url} alt="" className="w-full h-full object-cover" />
              </div>
              <div className="flex-1 min-w-0">
                <p className="text-xs font-bold text-ink-900 truncate">{item.product?.name}</p>
                <p className="text-[11px] text-ink-400">Số lượng: {item.quantity}</p>
              </div>
              <p className="text-xs font-bold text-ink-900 shrink-0">
                {formatCurrency((item.product?.price || 0) * item.quantity)}
              </p>
            </div>
          ))}
        </div>

        {/* Voucher / Coupon Section */}
        <div className="border-t border-cream-100 pt-4 space-y-2.5">
          <div className="flex items-center justify-between">
            <label className="text-xs font-bold text-ink-800 flex items-center gap-1.5">
              <Tag size={14} className="text-accent-500" />
              <span>Mã Giảm Giá / Voucher</span>
            </label>
            {availableVouchers.length > 0 && (
              <button
                type="button"
                onClick={onOpenVoucherModal}
                className="text-xs font-bold text-accent-600 hover:text-accent-700 hover:underline cursor-pointer flex items-center gap-1"
              >
                <span>Chọn mã ({availableVouchers.length})</span>
              </button>
            )}
          </div>

          {appliedVoucher ? (
            <div className="flex items-center justify-between p-3 bg-emerald-50/80 border border-emerald-300 rounded-2xl shadow-2xs">
              <div className="flex items-center gap-2.5 min-w-0">
                <div className="w-7 h-7 rounded-full bg-emerald-500 text-white flex items-center justify-center font-bold text-xs shrink-0 shadow-xs">
                  %
                </div>
                <div className="min-w-0">
                  <div className="font-mono font-bold text-xs text-emerald-900 tracking-wide uppercase truncate">
                    {appliedVoucher.code}
                  </div>
                  <p className="text-[11px] font-semibold text-emerald-600">
                    Đã giảm {formatCurrency(appliedVoucher.discount_amount)}
                  </p>
                </div>
              </div>
              <button
                type="button"
                onClick={onRemoveVoucher}
                className="p-1.5 text-emerald-700 hover:text-rose-600 hover:bg-emerald-100 rounded-xl transition-colors cursor-pointer shrink-0"
                title="Hủy áp dụng mã"
              >
                <X size={15} />
              </button>
            </div>
          ) : (
            <div className="flex gap-2 min-w-0">
              <div className="relative flex-1 min-w-0">
                <input
                  type="text"
                  value={voucherCodeInput}
                  onChange={(e) => onChangeVoucherCode(e.target.value.toUpperCase())}
                  placeholder="NHẬP MÃ..."
                  className="w-full px-3 py-2 text-xs font-mono font-bold uppercase tracking-wider border border-cream-300 dark:border-ink-700 rounded-xl focus:border-accent-500 focus:outline-hidden bg-white dark:bg-ink-800 dark:text-cream-100 placeholder:text-ink-400 dark:placeholder:text-ink-500"
                />
              </div>
              <button
                type="button"
                onClick={onApplyVoucher}
                disabled={voucherLoading || !voucherCodeInput.trim()}
                className="px-4 py-2 bg-ink-800 dark:bg-accent-600 hover:bg-accent-500 dark:hover:bg-accent-500 text-white rounded-xl text-xs font-bold transition-all disabled:opacity-40 cursor-pointer shadow-2xs active:scale-95 shrink-0"
              >
                {voucherLoading ? 'Đang áp dụng...' : 'Áp dụng'}
              </button>
            </div>
          )}
        </div>

        {/* Totals Breakdown */}
        <div className="border-t border-cream-100 pt-4 space-y-2.5 text-xs">
          <div className="flex justify-between">
            <span className="text-ink-500 font-medium">Tiền hàng:</span>
            <span className="font-bold text-ink-900">{formatCurrency(subtotal)}</span>
          </div>
          <div className="flex justify-between items-center gap-2">
            <span className="text-ink-500 font-medium">Phí ship ({shippingCalculation.carrier.name}):</span>
            {shippingCalculation.isFree ? (
              <span className="font-bold text-emerald-700 bg-emerald-50 px-2 py-0.5 rounded-md border border-emerald-200 shrink-0">
                Miễn phí (Freeship)
              </span>
            ) : (
              <span className="font-bold text-ink-900 shrink-0">{formatCurrency(shippingCalculation.fee)}</span>
            )}
          </div>
          {appliedVoucher && (
            <div className="flex justify-between items-center text-emerald-600">
              <span className="font-medium flex items-center gap-1">
                <span className="font-bold">%</span>
                <span>Voucher ({appliedVoucher.code}):</span>
              </span>
              <span className="font-bold">-{formatCurrency(appliedVoucher.discount_amount)}</span>
            </div>
          )}
        </div>

        <div className="border-t border-cream-100 pt-4">
          <div className="flex justify-between items-end mb-1">
            <span className="font-bold text-sm text-ink-800">Tổng thanh toán:</span>
            <span className="font-display font-bold text-2xl text-accent-600">{formatCurrency(total)}</span>
          </div>
          <p className="text-[11px] text-ink-400 text-right">Đã bao gồm VAT & phí bảo hiểm thiết bị</p>
        </div>

        <button
          type="submit"
          disabled={submitting}
          className="w-full btn-accent py-3.5 rounded-2xl font-bold text-sm shadow-md hover:shadow-lg transition-all disabled:opacity-60 cursor-pointer"
        >
          {submitting ? (
            <div className="flex items-center justify-center gap-2">
              <Loader2 size={18} className="animate-spin" />
              <span>Đang tạo đơn hàng...</span>
            </div>
          ) : (
            <div className="flex items-center justify-center gap-2">
              <Check size={18} />
              <span>Xác nhận đặt hàng</span>
            </div>
          )}
        </button>

        <div className="pt-2 flex items-center justify-center gap-2 text-[11px] text-ink-500 font-medium border-t border-cream-100">
          <ShieldCheck size={15} className="text-accent-500" />
          <span>Bảo hành chính hãng & đồng kiểm khi nhận hàng</span>
        </div>
      </div>
    </div>
  );
};
