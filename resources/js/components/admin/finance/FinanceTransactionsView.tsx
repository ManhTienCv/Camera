import React from 'react';
import {
  ArrowRightLeft,
  CheckCircle2,
  ChevronLeft,
  ChevronRight,
  Loader2,
  QrCode,
  Receipt,
  Sparkles,
} from 'lucide-react';
import { formatCurrency, formatDate } from '../../../lib/utils';
import type { FinanceTransactionItem, FinanceTransactionsData } from '../../../types';
import { GATEWAY_CONFIG, STATUS_CONFIG } from './financeConfig';

interface FinanceTransactionsViewProps {
  transactionsData: FinanceTransactionsData | null;
  loading: boolean;
  sortValue: string;
  onSortChange: (sort: string) => void;
  onPageChange: (newPage: number) => void;
  onOpenReconcile: (order: FinanceTransactionItem, allowedTransitions: string[]) => void;
}

export const FinanceTransactionsView: React.FC<FinanceTransactionsViewProps> = ({
  transactionsData,
  loading,
  sortValue,
  onSortChange,
  onPageChange,
  onOpenReconcile,
}) => {
  return (
    <div className="bg-white dark:bg-ink-900 rounded-3xl border border-cream-200 dark:border-ink-800 shadow-xs overflow-hidden space-y-4 p-5">
      <div className="flex flex-col sm:flex-row sm:items-center justify-between gap-3">
        <div>
          <h3 className="font-display font-bold text-base text-ink-900 dark:text-cream-50">
            Danh Sách Giao Dịch & Đối Soát Đơn Hàng
          </h3>
          <p className="text-xs text-ink-400 mt-0.5">
            Tổng cộng {transactionsData?.orders?.total || 0} giao dịch được ghi nhận trong hệ thống
          </p>
        </div>

        <div className="flex items-center gap-2">
          <span className="text-xs text-ink-400 font-bold shrink-0">Sắp xếp:</span>
          <select
            value={sortValue}
            onChange={(e) => onSortChange(e.target.value)}
            className="px-3 py-1.5 bg-cream-50 dark:bg-ink-950 border border-cream-200 dark:border-ink-700 rounded-xl text-xs text-ink-800 dark:text-cream-100 focus:outline-none focus:border-accent-500"
          >
            <option value="newest">Mới nhất trước</option>
            <option value="oldest">Cũ nhất trước</option>
            <option value="amount_desc">Số tiền cao nhất</option>
            <option value="amount_asc">Số tiền thấp nhất</option>
          </select>
        </div>
      </div>

      {loading ? (
        <div className="py-20 flex flex-col items-center justify-center text-center text-ink-400">
          <Loader2 size={32} className="animate-spin text-accent-500 mb-2" />
          <p className="text-xs">Đang tải danh sách giao dịch...</p>
        </div>
      ) : !transactionsData?.orders?.data?.length ? (
        <div className="py-16 text-center text-ink-400 space-y-2">
          <Receipt size={36} className="mx-auto text-ink-300 dark:text-ink-600" />
          <p className="text-sm font-bold text-ink-700 dark:text-cream-200">
            Không tìm thấy giao dịch nào
          </p>
          <p className="text-xs text-ink-400">Thử thay đổi điều kiện lọc hoặc đặt lại bộ lọc tìm kiếm.</p>
        </div>
      ) : (
        <div className="overflow-x-auto">
          <table className="w-full text-left text-xs">
            <thead>
              <tr className="border-b border-cream-200 dark:border-ink-800 bg-cream-50/60 dark:bg-ink-950/60 text-ink-500 dark:text-ink-400 font-bold uppercase tracking-wider text-[10px]">
                <th className="py-3 px-3.5">Mã Đơn</th>
                <th className="py-3 px-3.5">Khách Hàng</th>
                <th className="py-3 px-3.5">Thời Gian</th>
                <th className="py-3 px-3.5">Số Tiền</th>
                <th className="py-3 px-3.5">Cổng TT</th>
                <th className="py-3 px-3.5">Trạng Thái TT</th>
                <th className="py-3 px-3.5 text-right">Đối Soát COD</th>
              </tr>
            </thead>
            <tbody className="divide-y divide-cream-100 dark:divide-ink-800">
              {transactionsData.orders.data.map((order) => {
                const stCfg = STATUS_CONFIG[order.payment_status] || {
                  label: order.payment_status,
                  color: 'text-ink-600',
                  bg: 'bg-cream-100 dark:bg-ink-800',
                  border: 'border-cream-300',
                };
                const gwCfg = GATEWAY_CONFIG[order.gateway] || {
                  label: order.gateway || 'COD',
                  badge: 'bg-cream-100 text-ink-700',
                };

                const isCod = order.gateway === 'cod';
                const allowedTransitions = transactionsData?.codTransitions?.[order.payment_status] || [];
                const canTransition =
                  isCod && allowedTransitions.filter((t) => t !== order.payment_status).length > 0;

                return (
                  <tr
                    key={order.id}
                    className="hover:bg-cream-50/50 dark:hover:bg-ink-800/40 transition-colors"
                  >
                    <td className="py-3 px-3.5 font-bold text-ink-900 dark:text-cream-100">
                      #{order.order_code || order.id}
                    </td>

                    <td className="py-3 px-3.5">
                      <p className="font-bold text-ink-900 dark:text-cream-100">
                        {order.customer_name || order.name || 'Khách vãng lai'}
                      </p>
                      <p className="text-[10px] text-ink-400 font-mono">
                        {order.customer_phone || order.phone || 'Chưa có SĐT'}
                      </p>
                    </td>

                    <td className="py-3 px-3.5 text-ink-600 dark:text-cream-300 whitespace-nowrap">
                      {formatDate(order.created_at)}
                    </td>

                    <td className="py-3 px-3.5 font-extrabold text-ink-900 dark:text-cream-50 whitespace-nowrap">
                      {formatCurrency(order.total_amount || order.total_price || 0)}
                    </td>

                    <td className="py-3 px-3.5 whitespace-nowrap">
                      <span className={`px-2 py-0.5 rounded-full text-[10px] font-bold border ${gwCfg.badge}`}>
                        {gwCfg.label}
                      </span>
                    </td>

                    <td className="py-3 px-3.5 whitespace-nowrap">
                      <span
                        className={`px-2.5 py-0.5 rounded-full text-[10px] font-bold border ${stCfg.bg} ${stCfg.color} ${stCfg.border}`}
                      >
                        {stCfg.label}
                      </span>
                    </td>

                    <td className="py-3 px-3.5 text-right whitespace-nowrap">
                      {canTransition ? (
                        <button
                          type="button"
                          onClick={() => onOpenReconcile(order, allowedTransitions)}
                          className="inline-flex items-center gap-1.5 px-3 py-1.5 rounded-xl text-xs font-bold text-accent-700 dark:text-accent-300 bg-accent-50 dark:bg-accent-950/60 border border-accent-200/90 dark:border-accent-800/80 hover:bg-accent-500 hover:text-white dark:hover:bg-accent-600 dark:hover:text-white transition-all duration-200 cursor-pointer shadow-2xs hover:shadow-xs active:scale-95 group"
                          title="Mở bảng đối soát giao dịch COD"
                        >
                          <ArrowRightLeft
                            size={13}
                            className="text-accent-600 dark:text-accent-400 group-hover:text-white group-hover:rotate-180 transition-all duration-300"
                          />
                          <span>Đối soát COD</span>
                        </button>
                      ) : isCod ? (
                        order.payment_status === 'paid' ? (
                          <span className="inline-flex items-center gap-1 px-2.5 py-1 rounded-xl text-[10px] font-bold bg-emerald-50 dark:bg-emerald-950/40 text-emerald-700 dark:text-emerald-300 border border-emerald-200/70 dark:border-emerald-800/60 shadow-2xs">
                            <CheckCircle2 size={11} className="text-emerald-500" />
                            Đã thu tiền COD
                          </span>
                        ) : order.payment_status === 'refunded' ? (
                          <span className="inline-flex items-center gap-1 px-2.5 py-1 rounded-xl text-[10px] font-bold bg-sky-50 dark:bg-sky-950/40 text-sky-700 dark:text-sky-300 border border-sky-200/70 dark:border-sky-800/60 shadow-2xs">
                            <ArrowRightLeft size={11} className="text-sky-500" />
                            Đã hoàn tiền
                          </span>
                        ) : (
                          <span className="inline-flex items-center gap-1 px-2.5 py-1 rounded-xl text-[10px] font-bold bg-cream-100 dark:bg-ink-800 text-ink-500 dark:text-cream-400 border border-cream-200 dark:border-ink-700 shadow-2xs">
                            <CheckCircle2 size={11} className="text-ink-400" />
                            Đã kết thúc
                          </span>
                        )
                      ) : order.gateway === 'vietqr' || order.gateway === 'bank_transfer' ? (
                        <span className="inline-flex items-center gap-1 px-2.5 py-1 rounded-xl text-[10px] font-bold bg-emerald-50 dark:bg-emerald-950/40 text-emerald-700 dark:text-emerald-300 border border-emerald-200/80 dark:border-emerald-900/50 shadow-2xs">
                          <QrCode size={11} className="text-emerald-500" />
                          Tự động VietQR
                        </span>
                      ) : order.gateway === 'momo' ? (
                        <span className="inline-flex items-center gap-1 px-2.5 py-1 rounded-xl text-[10px] font-bold bg-pink-50 dark:bg-pink-950/40 text-pink-700 dark:text-pink-300 border border-pink-200/80 dark:border-pink-900/50 shadow-2xs">
                          <Sparkles size={11} className="text-pink-500" />
                          Tự động MoMo
                        </span>
                      ) : (
                        <span className="inline-flex items-center gap-1 px-2.5 py-1 rounded-xl text-[10px] font-bold bg-cream-100 dark:bg-ink-800 text-ink-600 dark:text-cream-300 border border-cream-200 dark:border-ink-700 shadow-2xs">
                          Đối soát hệ thống
                        </span>
                      )}
                    </td>
                  </tr>
                );
              })}
            </tbody>
          </table>
        </div>
      )}

      {transactionsData && transactionsData.orders.last_page > 1 && (
        <div className="flex items-center justify-between pt-4 border-t border-cream-200 dark:border-ink-800 text-xs">
          <span className="text-ink-400">
            Hiển thị trang {transactionsData.orders.current_page} / {transactionsData.orders.last_page}
          </span>
          <div className="flex items-center gap-1.5">
            <button
              type="button"
              disabled={transactionsData.orders.current_page <= 1}
              onClick={() => onPageChange(transactionsData.orders.current_page - 1)}
              className="px-3 py-1.5 rounded-xl border border-cream-200 dark:border-ink-700 bg-cream-50 dark:bg-ink-950 text-ink-700 dark:text-cream-200 disabled:opacity-40 disabled:cursor-not-allowed hover:bg-cream-100 cursor-pointer"
            >
              <ChevronLeft size={14} />
            </button>
            <button
              type="button"
              disabled={transactionsData.orders.current_page >= transactionsData.orders.last_page}
              onClick={() => onPageChange(transactionsData.orders.current_page + 1)}
              className="px-3 py-1.5 rounded-xl border border-cream-200 dark:border-ink-700 bg-cream-50 dark:bg-ink-950 text-ink-700 dark:text-cream-200 disabled:opacity-40 disabled:cursor-not-allowed hover:bg-cream-100 cursor-pointer"
            >
              <ChevronRight size={14} />
            </button>
          </div>
        </div>
      )}
    </div>
  );
};
