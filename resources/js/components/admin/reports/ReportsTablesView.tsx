import React, { useState } from 'react';
import { Award, PackageCheck } from 'lucide-react';
import { formatCurrency } from '../../../lib/utils';
import type { CategoryRevenueItem, PeriodRevenueItem, TopSellingProductItem } from '../../../types';
import { MiniPagination } from './MiniPagination';

interface ReportsTablesViewProps {
  topSellingProducts: TopSellingProductItem[];
  categoryRevenue: CategoryRevenueItem[];
  revenueByDate: PeriodRevenueItem[];
  revenueByMonth: PeriodRevenueItem[];
  revenueByYear: PeriodRevenueItem[];
}

const DAILY_PAGE_SIZE = 7;
const MONTHLY_PAGE_SIZE = 6;
const YEARLY_PAGE_SIZE = 5;
const CATEGORY_PAGE_SIZE = 5;
const TOP_PRODUCTS_PAGE_SIZE = 5;

export const ReportsTablesView: React.FC<ReportsTablesViewProps> = ({
  topSellingProducts,
  categoryRevenue,
  revenueByDate,
  revenueByMonth,
  revenueByYear,
}) => {
  const [dailyPage, setDailyPage] = useState(1);
  const [monthlyPage, setMonthlyPage] = useState(1);
  const [yearlyPage, setYearlyPage] = useState(1);
  const [categoryPage, setCategoryPage] = useState(1);
  const [topProductsPage, setTopProductsPage] = useState(1);

  const dailyTotalPages = Math.max(1, Math.ceil(revenueByDate.length / DAILY_PAGE_SIZE));
  const paginatedDaily = revenueByDate.slice((dailyPage - 1) * DAILY_PAGE_SIZE, dailyPage * DAILY_PAGE_SIZE);

  const monthlyTotalPages = Math.max(1, Math.ceil(revenueByMonth.length / MONTHLY_PAGE_SIZE));
  const paginatedMonthly = revenueByMonth.slice(
    (monthlyPage - 1) * MONTHLY_PAGE_SIZE,
    monthlyPage * MONTHLY_PAGE_SIZE
  );

  const yearlyTotalPages = Math.max(1, Math.ceil(revenueByYear.length / YEARLY_PAGE_SIZE));
  const paginatedYearly = revenueByYear.slice((yearlyPage - 1) * YEARLY_PAGE_SIZE, yearlyPage * YEARLY_PAGE_SIZE);

  const categoryTotalPages = Math.max(1, Math.ceil(categoryRevenue.length / CATEGORY_PAGE_SIZE));
  const paginatedCategory = categoryRevenue.slice(
    (categoryPage - 1) * CATEGORY_PAGE_SIZE,
    categoryPage * CATEGORY_PAGE_SIZE
  );

  const topProductsTotalPages = Math.max(1, Math.ceil(topSellingProducts.length / TOP_PRODUCTS_PAGE_SIZE));
  const paginatedTopProducts = topSellingProducts.slice(
    (topProductsPage - 1) * TOP_PRODUCTS_PAGE_SIZE,
    topProductsPage * TOP_PRODUCTS_PAGE_SIZE
  );

  const totalCatRev = categoryRevenue.reduce<number>(
    (acc, cur) => acc + Number(cur?.total_revenue || 0),
    0
  );

  return (
    <div className="space-y-6">
      {/* Top Selling Products Card */}
      {topSellingProducts.length > 0 && (
        <div className="bg-white dark:bg-ink-900 rounded-3xl border border-cream-200 dark:border-ink-800 shadow-2xs overflow-hidden">
          <div className="p-5 border-b border-cream-100 dark:border-ink-800 flex items-center justify-between">
            <div>
              <h4 className="font-bold text-base text-ink-900 dark:text-cream-50 flex items-center gap-2">
                <Award size={18} className="text-amber-500" />
                Top 5 Sản phẩm Bán chạy nhất
              </h4>
              <p className="text-xs text-ink-500 dark:text-ink-400 mt-0.5">
                Xếp hạng sản phẩm có lượt bán và doanh thu cao nhất của CameraHub.
              </p>
            </div>
            <span className="text-xs font-bold text-ink-500 dark:text-ink-400 bg-cream-100 dark:bg-ink-800 px-2.5 py-1 rounded-xl">
              {topSellingProducts.length} sản phẩm dẫn đầu
            </span>
          </div>
          <div className="overflow-x-auto">
            <table className="w-full text-left border-collapse text-sm">
              <thead>
                <tr className="bg-cream-50 dark:bg-ink-800/60 border-b border-cream-200 dark:border-ink-800 text-xs font-bold text-ink-600 dark:text-ink-300 uppercase">
                  <th className="py-3.5 px-6 w-16 text-center">Hạng</th>
                  <th className="py-3.5 px-6">Sản phẩm</th>
                  <th className="py-3.5 px-6 text-right">Đơn giá niêm yết</th>
                  <th className="py-3.5 px-6 text-right">Đã bán</th>
                  <th className="py-3.5 px-6 text-right">Tổng doanh số</th>
                </tr>
              </thead>
              <tbody className="divide-y divide-cream-100 dark:divide-ink-800">
                {paginatedTopProducts.map((p, idx) => {
                  const absoluteRank = (topProductsPage - 1) * TOP_PRODUCTS_PAGE_SIZE + idx;
                  const medalBg =
                    absoluteRank === 0
                      ? 'bg-amber-100 text-amber-700 dark:bg-amber-900/50 dark:text-amber-300 border-amber-300'
                      : absoluteRank === 1
                      ? 'bg-slate-100 text-slate-700 dark:bg-slate-800 dark:text-slate-300 border-slate-300'
                      : absoluteRank === 2
                      ? 'bg-orange-100 text-orange-700 dark:bg-orange-950/60 dark:text-orange-300 border-orange-300'
                      : 'bg-cream-100 text-ink-600 dark:bg-ink-800 dark:text-ink-400 border-cream-200';

                  return (
                    <tr key={p.id || idx} className="hover:bg-cream-50/50 dark:hover:bg-ink-800/40 transition-colors">
                      <td className="py-3.5 px-6 text-center">
                        <span
                          className={`inline-flex items-center justify-center w-7 h-7 rounded-xl text-xs font-bold border ${medalBg}`}
                        >
                          #{absoluteRank + 1}
                        </span>
                      </td>
                      <td className="py-3.5 px-6">
                        <div className="flex items-center gap-3">
                          {p.image_url ? (
                            <img
                              src={p.image_url}
                              alt={p.name}
                              className="w-10 h-10 rounded-xl object-cover border border-cream-200 dark:border-ink-700 shrink-0"
                            />
                          ) : (
                            <div className="w-10 h-10 rounded-xl bg-cream-100 dark:bg-ink-800 flex items-center justify-center text-ink-400 shrink-0">
                              <PackageCheck size={18} />
                            </div>
                          )}
                          <div>
                            <p className="font-semibold text-ink-900 dark:text-cream-50 leading-tight">{p.name}</p>
                            <span className="text-[11px] text-ink-400 dark:text-ink-500 font-mono">Mã SP: #{p.id}</span>
                          </div>
                        </div>
                      </td>
                      <td className="py-3.5 px-6 text-right font-mono text-ink-700 dark:text-ink-300">
                        {formatCurrency(p.price)}
                      </td>
                      <td className="py-3.5 px-6 text-right">
                        <span className="font-bold text-ink-900 dark:text-cream-50 font-mono">
                          {Number(p.sold_qty || 0).toLocaleString('vi-VN')}
                        </span>
                        <span className="text-xs text-ink-400 ml-1">máy</span>
                      </td>
                      <td className="py-3.5 px-6 text-right font-bold text-accent-600 dark:text-accent-400 font-mono">
                        {formatCurrency(p.total_revenue)}
                      </td>
                    </tr>
                  );
                })}
              </tbody>
            </table>
          </div>
          <MiniPagination
            currentPage={topProductsPage}
            totalPages={topProductsTotalPages}
            totalItems={topSellingProducts.length}
            pageSize={TOP_PRODUCTS_PAGE_SIZE}
            itemName="sản phẩm"
            onPageChange={setTopProductsPage}
          />
        </div>
      )}

      {/* Category Revenue Table */}
      <div className="bg-white dark:bg-ink-900 rounded-3xl border border-cream-200 dark:border-ink-800 shadow-2xs overflow-hidden">
        <div className="p-5 border-b border-cream-100 dark:border-ink-800 flex items-center justify-between">
          <div>
            <h4 className="font-bold text-base text-ink-900 dark:text-cream-50">Doanh thu theo danh mục sản phẩm</h4>
            <p className="text-xs text-ink-500 dark:text-ink-400 mt-0.5">
              Tính theo giá trị sản phẩm khi khách đặt mua, không tính phí vận chuyển.
            </p>
          </div>
        </div>
        <div className="overflow-x-auto">
          <table className="w-full text-left border-collapse text-sm">
            <thead>
              <tr className="bg-cream-50 dark:bg-ink-800/60 border-b border-cream-200 dark:border-ink-800 text-xs font-bold text-ink-600 dark:text-ink-300 uppercase">
                <th className="py-3.5 px-6">Danh mục</th>
                <th className="py-3.5 px-6 text-right">Số lượng bán</th>
                <th className="py-3.5 px-6 text-right">Doanh thu</th>
                <th className="py-3.5 px-6 text-right">Tỷ trọng</th>
              </tr>
            </thead>
            <tbody className="divide-y divide-cream-100 dark:divide-ink-800">
              {categoryRevenue.length === 0 ? (
                <tr>
                  <td colSpan={4} className="py-8 text-center text-ink-400 dark:text-ink-500 text-xs">
                    Chưa có doanh thu phát sinh theo danh mục.
                  </td>
                </tr>
              ) : (
                paginatedCategory.map((item, idx) => {
                  const itemRev = Number(item?.total_revenue || 0);
                  const sharePct = totalCatRev > 0 ? Math.round((itemRev / totalCatRev) * 100) : 0;

                  return (
                    <tr key={item.category_id ?? idx} className="hover:bg-cream-50/50 dark:hover:bg-ink-800/40 transition-colors">
                      <td className="py-3.5 px-6 font-semibold text-ink-900 dark:text-cream-50">
                        {item?.category_name || `Danh mục #${item?.category_id}`}
                      </td>
                      <td className="py-3.5 px-6 text-right font-mono text-ink-700 dark:text-ink-300">
                        {Number(item?.total_qty || 0).toLocaleString('vi-VN')}
                      </td>
                      <td className="py-3.5 px-6 text-right font-bold text-accent-600 dark:text-accent-400 font-mono">
                        {formatCurrency(itemRev)}
                      </td>
                      <td className="py-3.5 px-6 text-right">
                        <span className="px-2 py-0.5 rounded-full text-xs font-bold bg-cream-100 dark:bg-ink-800 text-ink-700 dark:text-ink-300 font-mono">
                          {sharePct}%
                        </span>
                      </td>
                    </tr>
                  );
                })
              )}
            </tbody>
          </table>
        </div>
        <MiniPagination
          currentPage={categoryPage}
          totalPages={categoryTotalPages}
          totalItems={categoryRevenue.length}
          pageSize={CATEGORY_PAGE_SIZE}
          itemName="danh mục"
          onPageChange={setCategoryPage}
        />
      </div>

      {/* Daily Revenue Table */}
      <div className="bg-white dark:bg-ink-900 rounded-3xl border border-cream-200 dark:border-ink-800 shadow-2xs overflow-hidden">
        <div className="p-5 border-b border-cream-100 dark:border-ink-800 flex items-center justify-between">
          <div>
            <h4 className="font-bold text-base text-ink-900 dark:text-cream-50">
              Doanh thu theo ngày (30 ngày gần nhất)
            </h4>
            <p className="text-xs text-ink-500 dark:text-ink-400 mt-0.5">
              Biến động doanh thu và lượng đơn thanh toán mỗi ngày (7 ngày / trang)
            </p>
          </div>
          <span className="text-xs font-bold text-ink-500 dark:text-ink-400 bg-cream-100 dark:bg-ink-800 px-2.5 py-1 rounded-xl">
            Trang {dailyPage} / {dailyTotalPages}
          </span>
        </div>
        <div className="overflow-x-auto">
          <table className="w-full text-left border-collapse text-sm">
            <thead>
              <tr className="bg-cream-50 dark:bg-ink-800/60 border-b border-cream-200 dark:border-ink-800 text-xs font-bold text-ink-600 dark:text-ink-300 uppercase">
                <th className="py-3 px-6">Ngày</th>
                <th className="py-3 px-6 text-right">Số đơn đã thanh toán</th>
                <th className="py-3 px-6 text-right">Doanh thu</th>
              </tr>
            </thead>
            <tbody className="divide-y divide-cream-100 dark:divide-ink-800">
              {revenueByDate.length === 0 ? (
                <tr>
                  <td colSpan={3} className="py-8 text-center text-ink-400 dark:text-ink-500 text-xs">
                    Chưa có doanh thu theo ngày.
                  </td>
                </tr>
              ) : (
                paginatedDaily.map((row, idx) => (
                  <tr key={row.date ?? idx} className="hover:bg-cream-50/50 dark:hover:bg-ink-800/40 transition-colors">
                    <td className="py-3 px-6 font-mono text-ink-700 dark:text-ink-300">{row.date}</td>
                    <td className="py-3 px-6 text-right font-bold">
                      <span className="px-2.5 py-0.5 rounded-full bg-cream-100 dark:bg-ink-800 text-ink-800 dark:text-ink-200 text-xs font-mono">
                        {row.order_count} đơn
                      </span>
                    </td>
                    <td className="py-3 px-6 text-right font-semibold text-emerald-600 dark:text-emerald-400 font-mono">
                      {formatCurrency(row.total_revenue)}
                    </td>
                  </tr>
                ))
              )}
            </tbody>
          </table>
        </div>
        <MiniPagination
          currentPage={dailyPage}
          totalPages={dailyTotalPages}
          totalItems={revenueByDate.length}
          pageSize={DAILY_PAGE_SIZE}
          itemName="ngày"
          onPageChange={setDailyPage}
        />
      </div>

      {/* Monthly & Yearly Revenue Tables Grid */}
      <div className="grid grid-cols-1 md:grid-cols-2 gap-6">
        <div className="bg-white dark:bg-ink-900 rounded-3xl border border-cream-200 dark:border-ink-800 shadow-2xs overflow-hidden flex flex-col justify-between">
          <div>
            <div className="p-5 border-b border-cream-100 dark:border-ink-800 flex items-center justify-between">
              <div>
                <h4 className="font-bold text-base text-ink-900 dark:text-cream-50">Doanh thu theo tháng</h4>
                <p className="text-xs text-ink-500 dark:text-ink-400 mt-0.5">12 tháng gần nhất (6 tháng / trang)</p>
              </div>
              <span className="text-xs font-bold text-ink-500 dark:text-ink-400 bg-cream-100 dark:bg-ink-800 px-2 py-0.5 rounded-lg">
                {monthlyPage}/{monthlyTotalPages}
              </span>
            </div>
            <div className="overflow-x-auto">
              <table className="w-full text-left border-collapse text-sm">
                <thead>
                  <tr className="bg-cream-50 dark:bg-ink-800/60 border-b border-cream-200 dark:border-ink-800 text-xs font-bold text-ink-600 dark:text-ink-300 uppercase">
                    <th className="py-3 px-5">Tháng</th>
                    <th className="py-3 px-5 text-right">Số đơn</th>
                    <th className="py-3 px-5 text-right">Doanh thu</th>
                  </tr>
                </thead>
                <tbody className="divide-y divide-cream-100 dark:divide-ink-800">
                  {revenueByMonth.length === 0 ? (
                    <tr>
                      <td colSpan={3} className="py-6 text-center text-ink-400 dark:text-ink-500 text-xs">
                        Chưa có dữ liệu.
                      </td>
                    </tr>
                  ) : (
                    paginatedMonthly.map((m, idx) => (
                      <tr key={m.month ?? idx} className="hover:bg-cream-50/50 dark:hover:bg-ink-800/40 transition-colors">
                        <td className="py-3 px-5 font-mono text-ink-700 dark:text-ink-300">{m.month}</td>
                        <td className="py-3 px-5 text-right font-semibold text-ink-800 dark:text-ink-200 font-mono">
                          {m.order_count}
                        </td>
                        <td className="py-3 px-5 text-right font-bold text-accent-600 dark:text-accent-400 font-mono">
                          {formatCurrency(m.total_revenue)}
                        </td>
                      </tr>
                    ))
                  )}
                </tbody>
              </table>
            </div>
          </div>
          <MiniPagination
            currentPage={monthlyPage}
            totalPages={monthlyTotalPages}
            totalItems={revenueByMonth.length}
            pageSize={MONTHLY_PAGE_SIZE}
            itemName="tháng"
            onPageChange={setMonthlyPage}
          />
        </div>

        <div className="bg-white dark:bg-ink-900 rounded-3xl border border-cream-200 dark:border-ink-800 shadow-2xs overflow-hidden flex flex-col justify-between">
          <div>
            <div className="p-5 border-b border-cream-100 dark:border-ink-800 flex items-center justify-between">
              <div>
                <h4 className="font-bold text-base text-ink-900 dark:text-cream-50">Doanh thu theo năm</h4>
                <p className="text-xs text-ink-500 dark:text-ink-400 mt-0.5">
                  Tổng kết lũy kế theo từng năm tài chính
                </p>
              </div>
              <span className="text-xs font-bold text-ink-500 dark:text-ink-400 bg-cream-100 dark:bg-ink-800 px-2 py-0.5 rounded-lg">
                {revenueByYear.length} năm
              </span>
            </div>
            <div className="overflow-x-auto">
              <table className="w-full text-left border-collapse text-sm">
                <thead>
                  <tr className="bg-cream-50 dark:bg-ink-800/60 border-b border-cream-200 dark:border-ink-800 text-xs font-bold text-ink-600 dark:text-ink-300 uppercase">
                    <th className="py-3 px-5">Năm</th>
                    <th className="py-3 px-5 text-right">Số đơn</th>
                    <th className="py-3 px-5 text-right">Doanh thu</th>
                  </tr>
                </thead>
                <tbody className="divide-y divide-cream-100 dark:divide-ink-800">
                  {revenueByYear.length === 0 ? (
                    <tr>
                      <td colSpan={3} className="py-6 text-center text-ink-400 dark:text-ink-500 text-xs">
                        Chưa có dữ liệu.
                      </td>
                    </tr>
                  ) : (
                    paginatedYearly.map((y, idx) => (
                      <tr key={y.year ?? idx} className="hover:bg-cream-50/50 dark:hover:bg-ink-800/40 transition-colors">
                        <td className="py-3 px-5 font-mono font-bold text-ink-800 dark:text-cream-50">{y.year}</td>
                        <td className="py-3 px-5 text-right font-semibold text-ink-800 dark:text-ink-200 font-mono">
                          {y.order_count}
                        </td>
                        <td className="py-3 px-5 text-right font-bold text-emerald-600 dark:text-emerald-400 font-mono">
                          {formatCurrency(y.total_revenue)}
                        </td>
                      </tr>
                    ))
                  )}
                </tbody>
              </table>
            </div>
          </div>
          <MiniPagination
            currentPage={yearlyPage}
            totalPages={yearlyTotalPages}
            totalItems={revenueByYear.length}
            pageSize={YEARLY_PAGE_SIZE}
            itemName="năm"
            onPageChange={setYearlyPage}
          />
        </div>
      </div>
    </div>
  );
};
