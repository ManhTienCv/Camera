import React from 'react';
import { ArrowRightLeft, Check, CheckCircle2, Loader2, X } from 'lucide-react';
import { formatCurrency } from '../../../lib/utils';
import { RECONCILE_STATUS_INFO, STATUS_CONFIG, type ReconcilingItemState } from './financeConfig';

interface FinanceReconcileModalProps {
  reconcilingItem: ReconcilingItemState | null;
  isUpdating: boolean;
  onSelectTarget: (targetKey: string) => void;
  onConfirm: () => void;
  onClose: () => void;
}

export const FinanceReconcileModal: React.FC<FinanceReconcileModalProps> = ({
  reconcilingItem,
  isUpdating,
  onSelectTarget,
  onConfirm,
  onClose,
}) => {
  if (!reconcilingItem) return null;

  return (
    <div
      className="fixed inset-0 w-screen h-screen min-h-[100dvh] z-[99999] bg-black/65 backdrop-blur-xs flex items-center justify-center p-4 cursor-pointer"
      onClick={() => !isUpdating && onClose()}
    >
      <div
        className="bg-white dark:bg-ink-900 rounded-3xl max-w-lg w-full p-6 shadow-2xl border border-cream-200 dark:border-ink-800 cursor-default animate-scale-up space-y-5"
        onClick={(e) => e.stopPropagation()}
      >
        <div className="flex items-start justify-between">
          <div className="flex items-center gap-3">
            <div className="w-11 h-11 rounded-2xl bg-accent-100 dark:bg-accent-950/60 text-accent-600 dark:text-accent-400 flex items-center justify-center shadow-xs">
              <ArrowRightLeft size={22} />
            </div>
            <div>
              <h4 className="text-base font-bold font-display text-ink-900 dark:text-cream-50">
                Đối soát thu hộ COD
              </h4>
              <p className="text-xs text-ink-400">
                Mã đơn hàng:{' '}
                <span className="font-mono font-bold text-ink-700 dark:text-cream-200">
                  #{reconcilingItem.order.order_code || reconcilingItem.order.id}
                </span>
              </p>
            </div>
          </div>
          <button
            type="button"
            disabled={isUpdating}
            onClick={onClose}
            className="p-1.5 rounded-xl text-ink-400 hover:text-ink-700 dark:hover:text-cream-200 hover:bg-cream-100 dark:hover:bg-ink-800 transition-colors cursor-pointer"
            aria-label="Đóng bảng đối soát"
          >
            <X size={18} />
          </button>
        </div>

        <div className="bg-cream-50 dark:bg-ink-950 p-4 rounded-2xl border border-cream-200 dark:border-ink-800 space-y-2.5 text-xs">
          <div className="flex items-center justify-between">
            <span className="text-ink-400">Khách hàng:</span>
            <span className="font-bold text-ink-800 dark:text-cream-200">
              {reconcilingItem.order.customer_name || reconcilingItem.order.name || 'Khách vãng lai'}
              {(reconcilingItem.order.customer_phone || reconcilingItem.order.phone) && (
                <span className="font-normal text-ink-400 font-mono ml-1.5">
                  ({reconcilingItem.order.customer_phone || reconcilingItem.order.phone})
                </span>
              )}
            </span>
          </div>
          <div className="flex items-center justify-between">
            <span className="text-ink-400">Trạng thái hiện tại:</span>
            <span className="inline-flex items-center gap-1 font-bold text-amber-600 dark:text-amber-400">
              {STATUS_CONFIG[reconcilingItem.order.payment_status]?.label || reconcilingItem.order.payment_status}
            </span>
          </div>
          <div className="flex items-center justify-between pt-2 border-t border-cream-200 dark:border-ink-800">
            <span className="text-ink-500 font-medium">Số tiền COD cần thu:</span>
            <span className="text-base font-extrabold text-accent-600 dark:text-accent-400">
              {formatCurrency(reconcilingItem.order.total_amount || reconcilingItem.order.total_price || 0)}
            </span>
          </div>
        </div>

        <div className="space-y-2.5">
          <label className="block text-xs font-bold uppercase tracking-wider text-ink-500 dark:text-cream-400">
            Chọn kết quả đối soát thực tế:
          </label>
          <div className="space-y-2">
            {reconcilingItem.availableTargets.map((targetKey) => {
              const isSelected = reconcilingItem.selectedTarget === targetKey;
              const targetMeta = RECONCILE_STATUS_INFO[targetKey] || {
                title: STATUS_CONFIG[targetKey]?.label || targetKey,
                description: 'Cập nhật trạng thái thanh toán của đơn hàng này.',
                icon: CheckCircle2,
                accentColor: 'text-accent-600 dark:text-accent-400',
                badgeText: 'Thay đổi',
                borderActiveClass: 'border-accent-500 ring-2 ring-accent-500/20',
                bgActiveClass: 'bg-accent-50/60 dark:bg-accent-950/40',
              };
              const TargetIcon = targetMeta.icon;

              return (
                <button
                  key={targetKey}
                  type="button"
                  onClick={() => onSelectTarget(targetKey)}
                  className={`w-full text-left p-3.5 rounded-2xl border transition-all cursor-pointer flex items-start gap-3.5 ${
                    isSelected
                      ? `${targetMeta.borderActiveClass} ${targetMeta.bgActiveClass}`
                      : 'border-cream-200 dark:border-ink-800 hover:border-cream-300 dark:hover:border-ink-700 bg-white dark:bg-ink-900/60'
                  }`}
                >
                  <div
                    className={`mt-0.5 w-5 h-5 rounded-full flex items-center justify-center shrink-0 border transition-all ${
                      isSelected
                        ? 'border-accent-500 bg-accent-500 text-white'
                        : 'border-cream-300 dark:border-ink-700 bg-transparent'
                    }`}
                  >
                    {isSelected && <Check size={12} strokeWidth={3} />}
                  </div>

                  <div className="flex-1 min-w-0">
                    <div className="flex items-center gap-2">
                      <span
                        className={`font-bold text-xs ${
                          isSelected ? 'text-ink-900 dark:text-cream-50' : 'text-ink-800 dark:text-cream-200'
                        }`}
                      >
                        {targetMeta.title}
                      </span>
                      <span className="text-[10px] font-semibold px-2 py-0.5 rounded-full bg-cream-100 dark:bg-ink-800 text-ink-500 dark:text-cream-400 border border-cream-200 dark:border-ink-700">
                        {targetMeta.badgeText}
                      </span>
                    </div>
                    <p className="text-[11px] text-ink-400 dark:text-ink-400 mt-0.5 leading-snug">
                      {targetMeta.description}
                    </p>
                  </div>

                  <div
                    className={`shrink-0 p-1.5 rounded-xl ${
                      isSelected ? 'bg-white dark:bg-ink-800 shadow-2xs' : 'text-ink-300 dark:text-ink-600'
                    }`}
                  >
                    <TargetIcon size={16} className={targetMeta.accentColor} />
                  </div>
                </button>
              );
            })}
          </div>
        </div>

        <p className="text-[11px] text-ink-400 leading-relaxed bg-cream-50/50 dark:bg-ink-950/50 p-2.5 rounded-xl border border-cream-200/60 dark:border-ink-800/60">
          💡 <span className="font-semibold text-ink-600 dark:text-cream-300">Ghi chú kiểm toán:</span> Thay đổi này sẽ đồng bộ ngay với báo cáo tài chính và lưu lịch sử xử lý của Quản trị viên.
        </p>

        <div className="flex items-center justify-end gap-2.5 pt-1">
          <button
            type="button"
            disabled={isUpdating}
            onClick={onClose}
            className="px-4 py-2 rounded-xl text-xs font-bold text-ink-700 dark:text-cream-200 bg-cream-100 dark:bg-ink-800 hover:bg-cream-200 dark:hover:bg-ink-700 transition-colors cursor-pointer"
          >
            Hủy bỏ
          </button>
          <button
            type="button"
            disabled={isUpdating || !reconcilingItem.selectedTarget}
            onClick={onConfirm}
            className="flex items-center gap-1.5 px-5 py-2 rounded-xl text-xs font-bold text-white bg-accent-500 hover:bg-accent-600 transition-all shadow-xs cursor-pointer active:scale-95 disabled:opacity-50"
          >
            {isUpdating ? <Loader2 size={13} className="animate-spin text-white" /> : <CheckCircle2 size={13} />}
            <span>Xác nhận đối soát</span>
          </button>
        </div>
      </div>
    </div>
  );
};
