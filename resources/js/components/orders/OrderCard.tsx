import React from 'react';
import {
  AlertCircle,
  CheckCircle2,
  Clock,
  CreditCard,
  Edit3,
  RotateCcw,
  Send,
  Star,
  Truck,
  XCircle,
} from 'lucide-react';
import { formatCurrency } from '../../lib/utils';
import type { Page } from '../../types';
import type { EnhancedOrder } from './types';
import { ORDER_STATUS_BADGE_MAP } from './orderStatusHelpers';

interface OrderCardProps {
  order: EnhancedOrder;
  payingAgainOrderId: string | null;
  confirmingOrderId: string | null;
  onNavigate: (page: Page) => void;
  onPayAgain: (orderId: string) => void;
  onConfirmPaid: (orderId: string) => void;
  onEditAddress: (order: EnhancedOrder) => void;
  onCancelOrder: (order: EnhancedOrder) => void;
  onTrackOrder: (order: EnhancedOrder) => void;
  onReturnOrder: (order: EnhancedOrder) => void;
  onRateOrder: (order: EnhancedOrder) => void;
  onRepurchase: (order: EnhancedOrder) => void;
}

export const OrderCard: React.FC<OrderCardProps> = ({
  order: ord,
  payingAgainOrderId,
  confirmingOrderId,
  onNavigate,
  onPayAgain,
  onConfirmPaid,
  onEditAddress,
  onCancelOrder,
  onTrackOrder,
  onReturnOrder,
  onRateOrder,
  onRepurchase,
}) => {
  const badgeMeta = ORDER_STATUS_BADGE_MAP[ord.status];
  const BadgeIcon = badgeMeta.icon;

  return (
    <div className="w-full bg-white dark:bg-ink-900 rounded-3xl border border-cream-200/90 dark:border-ink-800 shadow-xs p-6 sm:p-8 space-y-6 hover:shadow-md transition-shadow">
      {/* Order Card Header */}
      <div className="flex flex-wrap items-center justify-between gap-3 pb-4 border-b border-cream-100 dark:border-ink-800">
        <div>
          <span className="text-xs text-ink-400 dark:text-ink-500 font-medium">Mã đơn hàng:</span>
          <h4 className="font-display font-bold text-lg text-ink-900 dark:text-cream-50">{ord.order_code}</h4>
        </div>

        <div className="flex items-center gap-3">
          <span className={badgeMeta.badgeClass}>
            <BadgeIcon size={14} className={badgeMeta.iconClass} />
            <span>{ord.statusLabel}</span>
          </span>
          <span className="text-xs text-ink-500 dark:text-ink-400 font-semibold">{ord.date}</span>
        </div>
      </div>

      {/* Product Items List */}
      <div className="space-y-3">
        {ord.items.map((item, idx) => {
          const productTarget = item.slug || item.product_id;
          return (
            <div key={idx} className="flex items-center justify-between gap-4">
              <div
                className={`flex items-center gap-3 min-w-0 ${productTarget ? 'cursor-pointer group' : ''}`}
                onClick={() => {
                  if (productTarget) {
                    onNavigate({ name: 'product', slug: String(productTarget) });
                  }
                }}
                title={productTarget ? `Xem chi tiết ${item.name}` : undefined}
              >
                {item.image_url && (
                  <img
                    src={item.image_url}
                    alt={item.name}
                    className="w-10 h-10 rounded-xl object-cover border border-cream-200 dark:border-ink-700 shrink-0 group-hover:scale-105 group-hover:border-accent-500 transition-all duration-200 shadow-2xs"
                  />
                )}
                <span className="text-[11px] font-bold text-ink-600 dark:text-cream-300 bg-cream-100/90 dark:bg-ink-800 border border-cream-200 dark:border-ink-700 px-2.5 py-0.5 rounded-full shrink-0 group-hover:border-accent-400 transition-colors">
                  {item.categoryTag}
                </span>
                <span className="text-sm font-semibold text-ink-900 dark:text-cream-100 truncate group-hover:text-accent-600 dark:group-hover:text-accent-400 group-hover:underline transition-colors">
                  {item.name}{' '}
                  <span className="text-xs font-normal text-ink-400 dark:text-ink-500">x{item.quantity}</span>
                </span>
              </div>
              <span className="font-display font-bold text-sm text-ink-900 dark:text-cream-100 shrink-0">
                {formatCurrency(item.price * item.quantity)}
              </span>
            </div>
          );
        })}
      </div>

      {/* Shipping & Delivery Information Box */}
      <div className="bg-cream-50/60 dark:bg-ink-800/40 border border-cream-200/80 dark:border-ink-800 rounded-2xl p-5 space-y-4">
        <div className="flex flex-wrap items-center justify-between gap-2">
          <div className="flex items-center gap-2 text-xs font-bold text-ink-900 dark:text-cream-100">
            <Truck size={16} className="text-accent-500" />
            <span>Thông tin vận chuyển & Nhận hàng</span>
          </div>

          {ord.status === 'unpaid' && (
            <div className="flex items-center gap-2 flex-wrap">
              {ord.paymentMethod === 'VÍ ĐIỆN TỬ MOMO' && (
                <>
                  <button
                    onClick={() => onPayAgain(ord.id)}
                    disabled={payingAgainOrderId === ord.id}
                    className="inline-flex items-center gap-1.5 px-3 py-1 bg-pink-600 hover:bg-pink-700 text-white text-xs font-bold rounded-xl transition-all shadow-2xs active:scale-95 cursor-pointer disabled:opacity-50"
                    title="Thanh toán lại đơn hàng này qua MoMo"
                  >
                    <RotateCcw size={13} className={payingAgainOrderId === ord.id ? 'animate-spin' : ''} />
                    <span>Thanh toán lại MoMo</span>
                  </button>

                  <button
                    onClick={() => onConfirmPaid(ord.id)}
                    disabled={confirmingOrderId === ord.id}
                    className="inline-flex items-center gap-1.5 px-3 py-1 bg-emerald-50 hover:bg-emerald-100 text-emerald-700 border border-emerald-300 text-xs font-bold rounded-xl transition-all shadow-2xs active:scale-95 cursor-pointer disabled:opacity-50"
                    title="Xác nhận duyệt ngay nếu MoMo Sandbox bị treo hoặc quay tròn lâu"
                  >
                    <CheckCircle2 size={13} />
                    <span>Xác nhận đã thanh toán</span>
                  </button>
                </>
              )}

              <button
                onClick={() => onEditAddress(ord)}
                className="inline-flex items-center gap-1 px-3 py-1 bg-white dark:bg-ink-800 hover:bg-cream-100 dark:hover:bg-ink-700 border border-cream-200 dark:border-ink-700 text-ink-700 dark:text-cream-200 hover:text-accent-600 text-xs font-bold rounded-xl transition-colors cursor-pointer shadow-2xs"
              >
                <Edit3 size={13} />
                <span>Sửa Địa Chỉ</span>
              </button>

              <button
                onClick={() => onCancelOrder(ord)}
                className="inline-flex items-center gap-1 px-3 py-1 bg-rose-50 dark:bg-rose-950/40 hover:bg-rose-100 dark:hover:bg-rose-900/60 border border-rose-200 dark:border-rose-800 text-rose-600 dark:text-rose-400 text-xs font-bold rounded-xl transition-colors cursor-pointer shadow-2xs active:scale-95"
                title="Hủy đơn hàng này"
              >
                <XCircle size={13} />
                <span>Hủy đơn hàng</span>
              </button>
            </div>
          )}

          {ord.status === 'pending' && (
            <div className="flex items-center gap-2 flex-wrap">
              <button
                onClick={() => onEditAddress(ord)}
                className="inline-flex items-center gap-1 px-3 py-1 bg-white dark:bg-ink-800 hover:bg-cream-100 dark:hover:bg-ink-700 border border-cream-200 dark:border-ink-700 text-ink-700 dark:text-cream-200 hover:text-accent-600 text-xs font-bold rounded-xl transition-colors cursor-pointer shadow-2xs"
              >
                <Edit3 size={13} />
                <span>Sửa Địa Chỉ</span>
              </button>

              <button
                onClick={() => onCancelOrder(ord)}
                className="inline-flex items-center gap-1 px-3 py-1 bg-rose-50 dark:bg-rose-950/40 hover:bg-rose-100 dark:hover:bg-rose-900/60 border border-rose-200 dark:border-rose-800 text-rose-600 dark:text-rose-400 text-xs font-bold rounded-xl transition-colors cursor-pointer shadow-2xs active:scale-95"
                title="Hủy đơn hàng này"
              >
                <XCircle size={13} />
                <span>Hủy đơn hàng</span>
              </button>
            </div>
          )}

          {ord.status === 'shipping' && (
            <div className="flex items-center gap-2 flex-wrap">
              <button
                onClick={() => onCancelOrder(ord)}
                className="inline-flex items-center gap-1 px-3 py-1 bg-rose-50 dark:bg-rose-950/40 hover:bg-rose-100 dark:hover:bg-rose-900/60 border border-rose-200 dark:border-rose-800 text-rose-600 dark:text-rose-400 text-xs font-bold rounded-xl transition-colors cursor-pointer shadow-2xs active:scale-95"
                title="Hủy đơn hàng này"
              >
                <XCircle size={13} />
                <span>Hủy đơn</span>
              </button>

              <button
                onClick={() => onTrackOrder(ord)}
                className="inline-flex items-center gap-1.5 px-3.5 py-1.5 bg-blue-600 hover:bg-blue-700 text-white text-xs font-bold rounded-xl transition-all shadow-xs cursor-pointer active:scale-95"
              >
                <Send size={13} />
                <span>Tra Cứu Hành Trình</span>
              </button>
            </div>
          )}

          {ord.status === 'delivered' && (
            <div className="flex items-center gap-2 flex-wrap">
              <button
                onClick={() => onTrackOrder(ord)}
                className="inline-flex items-center gap-1.5 px-3.5 py-1.5 bg-blue-600 hover:bg-blue-700 text-white text-xs font-bold rounded-xl transition-all shadow-xs cursor-pointer active:scale-95"
              >
                <Send size={13} />
                <span>Tra Cứu Hành Trình</span>
              </button>
            </div>
          )}
        </div>

        {/* Recipient & Address Details */}
        <div className="grid grid-cols-1 md:grid-cols-2 gap-2 text-xs text-ink-700 dark:text-cream-200">
          <div>
            <span className="text-ink-400 dark:text-ink-500">Người nhận: </span>
            <strong className="text-ink-900 dark:text-cream-50">{ord.recipientName}</strong> ({ord.recipientPhone})
          </div>
          <div className="md:text-right">
            <span className="text-ink-400 dark:text-ink-500">Đối tác giao: </span>
            <strong className="text-accent-700 dark:text-accent-400 font-bold">{ord.shippingPartner}</strong>{' '}
            <span className="text-ink-400 dark:text-ink-500 font-mono">({ord.trackingCode})</span>
          </div>
          <div className="md:col-span-2">
            <span className="text-ink-400 dark:text-ink-500">Địa chỉ nhận hàng: </span>
            <span className="text-ink-800 dark:text-cream-200 font-medium">{ord.shippingAddress}</span>
          </div>
        </div>

        {/* Status Notice Callout Box */}
        {ord.status === 'unpaid' && (
          <div className="p-3.5 bg-amber-50/90 dark:bg-amber-950/30 border border-amber-300/80 dark:border-amber-800/60 rounded-xl text-xs text-amber-900 dark:text-amber-200 flex items-start gap-2.5">
            <CreditCard size={16} className="text-amber-600 shrink-0 mt-0.5" />
            <div>
              <strong>Đơn hàng đang chờ thanh toán:</strong> Đơn hàng {ord.order_code} chưa hoàn tất thanh toán qua{' '}
              {ord.paymentMethod}. Vui lòng bấm <strong>"Thanh toán lại MoMo"</strong> hoặc{' '}
              <strong>"Xác nhận đã thanh toán"</strong> để nhân viên tiến hành đóng gói hàng.
            </div>
          </div>
        )}

        {ord.status === 'pending' && (
          <div className="p-3.5 bg-amber-50/90 dark:bg-amber-950/30 border border-amber-200/80 dark:border-amber-800/60 rounded-xl text-xs text-amber-900 dark:text-amber-200 flex items-start gap-2.5">
            <Clock size={16} className="text-amber-600 shrink-0 mt-0.5" />
            <div>
              <strong>Đơn hàng đang chờ xử lý:</strong> Nhân viên kho đang chuẩn bị và đóng gói sản phẩm. Bạn có thể
              thay đổi địa chỉ hoặc bấm <strong>Hủy đơn hàng</strong> nếu không còn nhu cầu trước khi đơn được bàn giao
              vận chuyển.
            </div>
          </div>
        )}

        {ord.status === 'shipping' && (
          <div className="p-3.5 bg-blue-50/90 dark:bg-blue-950/30 border border-blue-200/80 dark:border-blue-800/60 rounded-xl text-xs text-blue-900 dark:text-blue-200 flex items-start gap-2.5">
            <Truck size={16} className="text-blue-600 shrink-0 mt-0.5" />
            <div>
              <strong>Đang vận chuyển:</strong> Đơn hàng {ord.order_code} đã được giao cho Shipper{' '}
              {ord.shippingPartner}. Bấm nút "Tra Cứu Hành Trình" ở trên để theo dõi vị trí kiện hàng.
            </div>
          </div>
        )}

        {ord.status === 'refund_pending' && (
          <div
            className={`p-3.5 rounded-xl text-xs flex items-start gap-2.5 border ${
              ord.refundRefCode || ord.paymentStatus === 'refunded'
                ? 'bg-emerald-50/90 dark:bg-emerald-950/30 border-emerald-300 dark:border-emerald-800 text-emerald-950 dark:text-emerald-200'
                : 'bg-amber-50/90 dark:bg-amber-950/30 border-amber-300/80 dark:border-amber-800/60 text-amber-900 dark:text-amber-200'
            }`}
          >
            <RotateCcw
              size={16}
              className={`shrink-0 mt-0.5 ${
                ord.refundRefCode || ord.paymentStatus === 'refunded' ? 'text-emerald-600' : 'text-amber-600'
              }`}
            />
            <div className="space-y-1">
              {ord.refundRefCode || ord.paymentStatus === 'refunded' ? (
                <>
                  <div>
                    <strong className="text-emerald-900 dark:text-emerald-100">Đã hoàn tiền thành công:</strong> Cửa
                    hàng đã thực hiện chuyển khoản hoàn tiền vào số tài khoản{' '}
                    <strong>
                      {ord.bankAccountNumber} ({ord.bankName} - {ord.bankAccountHolder})
                    </strong>
                    .
                  </div>
                  {ord.refundRefCode && (
                    <div className="font-bold text-emerald-800 dark:text-emerald-300">
                      Mã tham chiếu ngân hàng: <span className="font-mono">{ord.refundRefCode}</span>
                    </div>
                  )}
                  {ord.refundedAt && (
                    <div className="text-[11px] text-emerald-700 dark:text-emerald-400">
                      Thời gian hoàn tất: {new Date(ord.refundedAt).toLocaleString('vi-VN')}
                    </div>
                  )}
                </>
              ) : (
                <>
                  <div>
                    <strong>Yêu cầu trả hàng & hoàn tiền đang được xử lý:</strong> Đơn hàng {ord.order_code} đã được
                    tiếp nhận yêu cầu. Cửa hàng đang đối soát và sẽ chuyển khoản hoàn tiền vào số tài khoản{' '}
                    <strong>
                      {ord.bankAccountNumber} ({ord.bankName} - {ord.bankAccountHolder})
                    </strong>{' '}
                    trong vòng 24h làm việc.
                  </div>
                  {ord.cancelReason && (
                    <div className="text-amber-800 dark:text-amber-300 font-medium">Lý do: {ord.cancelReason}</div>
                  )}
                </>
              )}
            </div>
          </div>
        )}

        {ord.status === 'cancelled' && (
          <div className="p-3.5 bg-rose-50/90 dark:bg-rose-950/30 border border-rose-200/80 dark:border-rose-800/60 rounded-xl text-xs text-rose-900 dark:text-rose-200 flex items-start gap-2.5">
            <AlertCircle size={16} className="text-rose-600 shrink-0 mt-0.5" />
            <div>
              <strong>Đơn hàng đã được hủy:</strong> Đơn hàng {ord.order_code} đã dừng xử lý và số lượng sản phẩm đã được
              tự động hoàn lại kho.
              {ord.cancelReason && (
                <div className="mt-1 text-rose-700 dark:text-rose-300 font-medium">Lý do hủy: {ord.cancelReason}</div>
              )}
              {ord.refundRefCode && (
                <div className="mt-1 text-emerald-700 dark:text-emerald-400 font-bold">
                  ✓ Đã hoàn tiền qua ngân hàng. Mã GD: {ord.refundRefCode}
                </div>
              )}
            </div>
          </div>
        )}
      </div>

      {/* Card Footer */}
      <div className="pt-4 border-t border-cream-100 dark:border-ink-800 space-y-3.5">
        <div className="flex flex-wrap items-center justify-between gap-3">
          <div className="flex items-center gap-2 text-xs text-ink-600 dark:text-cream-200">
            <span className="text-ink-400 dark:text-ink-500">Phương thức thanh toán:</span>
            <span className="font-bold text-ink-900 dark:text-cream-50 uppercase px-2.5 py-1 rounded-xl bg-cream-100 dark:bg-ink-800 border border-cream-200 dark:border-ink-700 text-[11px] tracking-wide">
              {ord.paymentMethod}
            </span>
          </div>

          <div className="flex items-baseline gap-2">
            <span className="text-xs font-medium text-ink-500 dark:text-ink-400">Tổng thanh toán:</span>
            <span className="font-display text-lg sm:text-xl font-bold text-accent-600 dark:text-accent-400">
              {formatCurrency(ord.totalAmount)}
            </span>
          </div>
        </div>

        <div className="flex flex-wrap items-center justify-end gap-2.5 pt-1 border-t border-cream-100/60 dark:border-ink-800/60">
          {ord.status === 'unpaid' && (
            <>
              {ord.paymentMethod === 'VÍ ĐIỆN TỬ MOMO' && (
                <>
                  <button
                    onClick={() => onPayAgain(ord.id)}
                    disabled={payingAgainOrderId === ord.id}
                    className="px-4 py-2 rounded-xl bg-pink-600 hover:bg-pink-700 text-white text-xs font-bold transition-all cursor-pointer active:scale-95 shadow-xs flex items-center gap-1.5 disabled:opacity-50"
                  >
                    <RotateCcw size={13} className={payingAgainOrderId === ord.id ? 'animate-spin' : ''} />
                    <span>Thanh toán lại MoMo</span>
                  </button>
                  <button
                    onClick={() => onConfirmPaid(ord.id)}
                    disabled={confirmingOrderId === ord.id}
                    className="px-4 py-2 rounded-xl bg-emerald-600 hover:bg-emerald-700 text-white text-xs font-bold transition-all cursor-pointer active:scale-95 shadow-xs flex items-center gap-1.5 disabled:opacity-50"
                  >
                    <CheckCircle2 size={13} />
                    <span>Xác nhận đã thanh toán</span>
                  </button>
                </>
              )}
              <button
                onClick={() => onCancelOrder(ord)}
                className="px-4 py-2 rounded-xl bg-rose-50 hover:bg-rose-100 text-rose-600 dark:bg-rose-950/40 dark:text-rose-400 border border-rose-200 dark:border-rose-800 text-xs font-bold transition-all cursor-pointer active:scale-95 shadow-2xs flex items-center gap-1.5"
              >
                <XCircle size={14} />
                <span>Hủy đơn hàng</span>
              </button>
            </>
          )}

          {ord.status === 'pending' && (
            <button
              onClick={() => onCancelOrder(ord)}
              className="px-4 py-2 rounded-xl bg-rose-50 hover:bg-rose-100 text-rose-600 dark:bg-rose-950/40 dark:text-rose-400 border border-rose-200 dark:border-rose-800 text-xs font-bold transition-all cursor-pointer active:scale-95 shadow-2xs flex items-center gap-1.5"
            >
              <XCircle size={14} />
              <span>Hủy đơn hàng</span>
            </button>
          )}

          {ord.status === 'delivered' && (
            <>
              <button
                onClick={() => onReturnOrder(ord)}
                className="px-4 py-2 rounded-xl bg-amber-600 hover:bg-amber-700 text-white text-xs font-bold transition-all cursor-pointer active:scale-95 shadow-xs flex items-center gap-1.5"
                title="Yêu cầu trả hàng & hoàn tiền nếu sản phẩm gặp sự cố hoặc hư hỏng"
              >
                <RotateCcw size={13} />
                <span>Trả hàng / Hoàn tiền</span>
              </button>

              {ord.isReviewed ? (
                <button
                  onClick={() => onRateOrder(ord)}
                  className="px-4 py-2 rounded-xl bg-accent-50 dark:bg-accent-950/40 hover:bg-accent-100 text-accent-700 dark:text-accent-400 border border-accent-200/80 dark:border-accent-800 text-xs font-bold transition-all cursor-pointer shadow-2xs flex items-center gap-1.5"
                >
                  <CheckCircle2 size={14} className="text-accent-600" />
                  <span>Đã đánh giá</span>
                </button>
              ) : (
                <button
                  onClick={() => onRateOrder(ord)}
                  className="px-4 py-2 rounded-xl bg-accent-50 dark:bg-accent-950/50 hover:bg-accent-100 text-accent-700 dark:text-accent-400 border border-accent-200 dark:border-accent-800 text-xs font-bold transition-all cursor-pointer shadow-2xs active:scale-95 flex items-center gap-1.5"
                >
                  <Star size={14} className="text-accent-500 fill-accent-500" />
                  <span>Đánh giá sản phẩm</span>
                </button>
              )}
            </>
          )}

          <button
            onClick={() => onRepurchase(ord)}
            className="px-4 py-2 rounded-xl bg-cream-100 dark:bg-ink-800 hover:bg-cream-200 dark:hover:bg-ink-700 text-ink-800 dark:text-cream-100 text-xs font-bold transition-all cursor-pointer border border-cream-200 dark:border-ink-700 shadow-2xs active:scale-95 flex items-center gap-1.5"
          >
            <RotateCcw size={13} />
            <span>Mua lại</span>
          </button>
        </div>
      </div>
    </div>
  );
};
