import React from 'react';
import { DollarSign, ShoppingCart, TrendingUp, Users } from 'lucide-react';
import { formatCurrency } from '../../../lib/utils';

interface ReportsKpiGridProps {
  totalOrders: number;
  totalCustomers: number;
  totalRevenue: number;
  averageOrderValue: number;
}

export const ReportsKpiGrid: React.FC<ReportsKpiGridProps> = ({
  totalOrders,
  totalCustomers,
  totalRevenue,
  averageOrderValue,
}) => {
  return (
    <div className="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-4 gap-4">
      <div className="bg-white dark:bg-ink-900 p-5 rounded-3xl border border-cream-200 dark:border-ink-800 shadow-2xs flex items-center justify-between transition-all">
        <div>
          <p className="text-xs font-bold text-ink-400 dark:text-ink-500 uppercase tracking-wider">
            Tổng số đơn hàng
          </p>
          <h4 className="text-2xl font-display font-bold text-ink-900 dark:text-cream-50 mt-1">
            {totalOrders.toLocaleString('vi-VN')}
          </h4>
          <span className="text-[11px] text-ink-500 dark:text-ink-400 mt-0.5 inline-block">
            Đã ghi nhận toàn hệ thống
          </span>
        </div>
        <div className="w-12 h-12 rounded-2xl bg-blue-50 dark:bg-blue-950/40 text-blue-600 dark:text-blue-400 flex items-center justify-center shrink-0">
          <ShoppingCart size={22} />
        </div>
      </div>

      <div className="bg-white dark:bg-ink-900 p-5 rounded-3xl border border-cream-200 dark:border-ink-800 shadow-2xs flex items-center justify-between transition-all">
        <div>
          <p className="text-xs font-bold text-ink-400 dark:text-ink-500 uppercase tracking-wider">
            Tổng số khách hàng
          </p>
          <h4 className="text-2xl font-display font-bold text-ink-900 dark:text-cream-50 mt-1">
            {totalCustomers.toLocaleString('vi-VN')}
          </h4>
          <span className="text-[11px] text-ink-500 dark:text-ink-400 mt-0.5 inline-block">
            Tài khoản người dùng
          </span>
        </div>
        <div className="w-12 h-12 rounded-2xl bg-purple-50 dark:bg-purple-950/40 text-purple-600 dark:text-purple-400 flex items-center justify-center shrink-0">
          <Users size={22} />
        </div>
      </div>

      <div className="bg-white dark:bg-ink-900 p-5 rounded-3xl border border-cream-200 dark:border-ink-800 shadow-2xs flex items-center justify-between transition-all">
        <div>
          <p className="text-xs font-bold text-ink-400 dark:text-ink-500 uppercase tracking-wider">
            Tổng doanh thu
          </p>
          <h4 className="text-2xl font-display font-bold text-emerald-600 dark:text-emerald-400 mt-1">
            {formatCurrency(totalRevenue)}
          </h4>
          <span className="text-[11px] text-emerald-700/80 dark:text-emerald-400/80 mt-0.5 inline-block">
            Đơn đã hoàn tất thanh toán
          </span>
        </div>
        <div className="w-12 h-12 rounded-2xl bg-emerald-50 dark:bg-emerald-950/40 text-emerald-600 dark:text-emerald-400 flex items-center justify-center shrink-0">
          <DollarSign size={22} />
        </div>
      </div>

      <div className="bg-white dark:bg-ink-900 p-5 rounded-3xl border border-cream-200 dark:border-ink-800 shadow-2xs flex items-center justify-between transition-all">
        <div>
          <p className="text-xs font-bold text-ink-400 dark:text-ink-500 uppercase tracking-wider">
            Giá trị trung bình/đơn
          </p>
          <h4 className="text-2xl font-display font-bold text-accent-600 dark:text-accent-400 mt-1">
            {formatCurrency(averageOrderValue)}
          </h4>
          <span className="text-[11px] text-ink-500 dark:text-ink-400 mt-0.5 inline-block">
            AOV bình quân mỗi giỏ hàng
          </span>
        </div>
        <div className="w-12 h-12 rounded-2xl bg-accent-50 dark:bg-accent-950/40 text-accent-600 dark:text-accent-400 flex items-center justify-center shrink-0">
          <TrendingUp size={22} />
        </div>
      </div>
    </div>
  );
};
