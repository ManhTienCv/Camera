import React from 'react';
import { Filter, Search } from 'lucide-react';
import type { FinanceFilterParams } from '../../../types';
import { STATUS_CONFIG } from './financeConfig';

interface FinanceFilterBarProps {
  filters: FinanceFilterParams;
  onChangeFilters: React.Dispatch<React.SetStateAction<FinanceFilterParams>>;
  onApply: (e?: React.FormEvent) => void;
  onReset: () => void;
}

export const FinanceFilterBar: React.FC<FinanceFilterBarProps> = ({
  filters,
  onChangeFilters,
  onApply,
  onReset,
}) => {
  const hasActiveFilter = Boolean(
    filters.search ||
      filters.gateway ||
      filters.payment_status ||
      filters.date_from ||
      filters.date_to ||
      filters.min_amount ||
      filters.max_amount
  );

  return (
    <div className="bg-white dark:bg-ink-900 rounded-3xl border border-cream-200 dark:border-ink-800 p-5 shadow-xs space-y-4">
      <div className="flex items-center justify-between pb-3 border-b border-cream-100 dark:border-ink-800">
        <div className="flex items-center gap-2 text-ink-900 dark:text-cream-50 font-bold text-sm">
          <Filter size={16} className="text-accent-500" />
          <span>Bộ Lọc Dữ Liệu Tài Chính</span>
        </div>
        {hasActiveFilter && (
          <span className="px-2.5 py-0.5 rounded-full text-[10px] font-bold bg-accent-50 text-accent-700 dark:bg-accent-950 dark:text-accent-400 border border-accent-200 dark:border-accent-800">
            Đang kích hoạt bộ lọc
          </span>
        )}
      </div>

      <form onSubmit={onApply} className="grid grid-cols-1 sm:grid-cols-2 md:grid-cols-3 lg:grid-cols-4 gap-3 text-xs">
        <div>
          <label className="block font-bold text-ink-700 dark:text-cream-200 mb-1">
            Mã đơn / Khách hàng / SĐT
          </label>
          <div className="relative">
            <input
              type="text"
              value={filters.search || ''}
              onChange={(e) => onChangeFilters((p) => ({ ...p, search: e.target.value }))}
              placeholder="CAM-1002, 0988..."
              className="w-full pl-8 pr-3 py-2 bg-cream-50/80 dark:bg-ink-950 border border-cream-200 dark:border-ink-700 rounded-xl text-xs text-ink-900 dark:text-cream-50 focus:outline-none focus:border-accent-500"
            />
            <Search size={13} className="absolute left-2.5 top-1/2 -translate-y-1/2 text-ink-400" />
          </div>
        </div>

        <div>
          <label className="block font-bold text-ink-700 dark:text-cream-200 mb-1">Từ ngày tạo</label>
          <input
            type="date"
            value={filters.date_from || ''}
            onChange={(e) => onChangeFilters((p) => ({ ...p, date_from: e.target.value }))}
            className="w-full px-3 py-2 bg-cream-50/80 dark:bg-ink-950 border border-cream-200 dark:border-ink-700 rounded-xl text-xs text-ink-900 dark:text-cream-50 focus:outline-none focus:border-accent-500"
          />
        </div>

        <div>
          <label className="block font-bold text-ink-700 dark:text-cream-200 mb-1">Đến ngày tạo</label>
          <input
            type="date"
            value={filters.date_to || ''}
            onChange={(e) => onChangeFilters((p) => ({ ...p, date_to: e.target.value }))}
            className="w-full px-3 py-2 bg-cream-50/80 dark:bg-ink-950 border border-cream-200 dark:border-ink-700 rounded-xl text-xs text-ink-900 dark:text-cream-50 focus:outline-none focus:border-accent-500"
          />
        </div>

        <div>
          <label className="block font-bold text-ink-700 dark:text-cream-200 mb-1">Cổng thanh toán</label>
          <select
            value={filters.gateway || ''}
            onChange={(e) => onChangeFilters((p) => ({ ...p, gateway: e.target.value }))}
            className="w-full px-3 py-2 bg-cream-50/80 dark:bg-ink-950 border border-cream-200 dark:border-ink-700 rounded-xl text-xs text-ink-900 dark:text-cream-50 focus:outline-none focus:border-accent-500"
          >
            <option value="">-- Tất cả cổng --</option>
            <option value="cod">COD (Thanh toán khi nhận hàng)</option>
            <option value="momo">Ví điện tử MoMo</option>
            <option value="vietqr">Chuyển khoản VietQR 24/7</option>
            <option value="unknown">Chưa xác định</option>
          </select>
        </div>

        <div>
          <label className="block font-bold text-ink-700 dark:text-cream-200 mb-1">Trạng thái thanh toán</label>
          <select
            value={filters.payment_status || ''}
            onChange={(e) => onChangeFilters((p) => ({ ...p, payment_status: e.target.value }))}
            className="w-full px-3 py-2 bg-cream-50/80 dark:bg-ink-950 border border-cream-200 dark:border-ink-700 rounded-xl text-xs text-ink-900 dark:text-cream-50 focus:outline-none focus:border-accent-500"
          >
            <option value="">-- Tất cả trạng thái --</option>
            {Object.entries(STATUS_CONFIG).map(([stKey, cfg]) => (
              <option key={stKey} value={stKey}>
                {cfg.label}
              </option>
            ))}
          </select>
        </div>

        <div>
          <label className="block font-bold text-ink-700 dark:text-cream-200 mb-1">Số tiền tối thiểu (VNĐ)</label>
          <input
            type="number"
            step="1000"
            value={filters.min_amount || ''}
            onChange={(e) => onChangeFilters((p) => ({ ...p, min_amount: e.target.value }))}
            placeholder="Từ 0đ..."
            className="w-full px-3 py-2 bg-cream-50/80 dark:bg-ink-950 border border-cream-200 dark:border-ink-700 rounded-xl text-xs text-ink-900 dark:text-cream-50 focus:outline-none focus:border-accent-500"
          />
        </div>

        <div>
          <label className="block font-bold text-ink-700 dark:text-cream-200 mb-1">Số tiền tối đa (VNĐ)</label>
          <input
            type="number"
            step="1000"
            value={filters.max_amount || ''}
            onChange={(e) => onChangeFilters((p) => ({ ...p, max_amount: e.target.value }))}
            placeholder="Đến..."
            className="w-full px-3 py-2 bg-cream-50/80 dark:bg-ink-950 border border-cream-200 dark:border-ink-700 rounded-xl text-xs text-ink-900 dark:text-cream-50 focus:outline-none focus:border-accent-500"
          />
        </div>

        <div className="flex items-end gap-2">
          <button
            type="submit"
            className="flex-1 py-2 px-3 bg-accent-500 hover:bg-accent-600 text-white rounded-xl font-bold flex items-center justify-center gap-1.5 transition-all shadow-xs cursor-pointer active:scale-95"
          >
            <Filter size={13} />
            <span>Áp dụng</span>
          </button>
          <button
            type="button"
            onClick={onReset}
            className="py-2 px-3 bg-cream-100 dark:bg-ink-800 hover:bg-cream-200 dark:hover:bg-ink-700 text-ink-700 dark:text-cream-200 rounded-xl font-bold transition-colors cursor-pointer"
          >
            Đặt lại
          </button>
        </div>
      </form>
    </div>
  );
};
