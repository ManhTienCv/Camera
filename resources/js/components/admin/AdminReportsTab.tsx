import React, { useState, useEffect } from 'react';
import { BarChart3, Database, Loader2, RefreshCw, Table as TableIcon } from 'lucide-react';
import { api } from '../../lib/api';
import { GlidingIndicator } from '../ui/GlidingIndicator';
import type {
  CategoryRevenueItem,
  PeriodRevenueItem,
  ReportChartsData,
  ReportSummaryData,
  TopSellingProductItem,
} from '../../types';
import { toTypedArray } from './reports/MiniPagination';
import { ReportsKpiGrid } from './reports/ReportsKpiGrid';
import { ReportsTablesView } from './reports/ReportsTablesView';
import { ReportsChartsView } from './reports/ReportsChartsView';

export const AdminReportsTab: React.FC = () => {
  const [subTab, setSubTab] = useState<'tables' | 'charts'>('tables');
  const [summaryData, setSummaryData] = useState<ReportSummaryData | null>(null);
  const [chartsData, setChartsData] = useState<ReportChartsData | null>(null);
  const [loading, setLoading] = useState(true);

  const loadReportData = async (forceRefresh = false) => {
    setLoading(true);
    try {
      if (forceRefresh) {
        api.clearCache();
      }
      const [summary, charts] = await Promise.all([
        api.getAdminReportSummary(forceRefresh ? { refresh: true } : undefined).catch(() => null),
        api.getAdminReportCharts(forceRefresh ? { refresh: true } : undefined).catch(() => null),
      ]);
      setSummaryData(summary);
      setChartsData(charts);
    } catch (err) {
      console.error('Lỗi tải dữ liệu báo cáo:', err);
    } finally {
      setLoading(false);
    }
  };

  useEffect(() => {
    void loadReportData();
  }, []);

  if (loading && !summaryData) {
    return (
      <div className="py-24 flex flex-col items-center justify-center text-center text-ink-400 dark:text-ink-500">
        <Loader2 size={32} className="animate-spin text-accent-500 mb-3" />
        <p className="text-sm font-medium">Đang tổng hợp báo cáo doanh thu và chỉ số kinh doanh...</p>
      </div>
    );
  }

  const totalOrders = summaryData?.totalOrders ?? 0;
  const totalCustomers = summaryData?.totalCustomers ?? 0;
  const totalRevenue = summaryData?.totalRevenue ?? 0;
  const averageOrderValue = totalOrders > 0 ? Math.round(totalRevenue / totalOrders) : 0;

  const categoryRevenue = toTypedArray<CategoryRevenueItem>(summaryData?.categoryRevenue);
  const revenueByDate = toTypedArray<PeriodRevenueItem>(summaryData?.revenueByDate);
  const revenueByMonth = toTypedArray<PeriodRevenueItem>(summaryData?.revenueByMonth);
  const revenueByYear = toTypedArray<PeriodRevenueItem>(summaryData?.revenueByYear);
  const topSellingProducts = toTypedArray<TopSellingProductItem>(summaryData?.topSellingProducts);

  return (
    <div className="space-y-6">
      {/* Top Header */}
      <div className="flex flex-col lg:flex-row lg:items-center lg:justify-between gap-4">
        <div>
          <div className="flex items-center gap-2.5">
            <h3 className="text-2xl font-display font-bold text-ink-900 dark:text-cream-50">
              Báo cáo & Phân tích Doanh thu
            </h3>
            <span className="px-2.5 py-0.5 rounded-full text-[11px] font-bold bg-emerald-100 text-emerald-800 dark:bg-emerald-900/40 dark:text-emerald-300 border border-emerald-200 dark:border-emerald-700/50 flex items-center gap-1">
              <Database size={11} /> Thời gian thực
            </span>
          </div>
          <p className="text-sm text-ink-500 dark:text-ink-400 mt-1">
            Tổng hợp đơn hàng đã thu tiền, doanh số theo danh mục, chu kỳ thời gian và top sản phẩm bán chạy.
          </p>
        </div>

        <div className="flex flex-wrap items-center gap-3">
          <div
            className="relative bg-cream-200/60 dark:bg-ink-800 p-1 rounded-2xl flex items-center gap-1 border border-cream-200 dark:border-ink-700 shadow-2xs"
            role="tablist"
            aria-label="Dạng xem báo cáo"
          >
            <button
              role="tab"
              aria-selected={subTab === 'tables'}
              onClick={() => setSubTab('tables')}
              className={`relative px-3.5 py-1.5 rounded-xl text-xs font-bold transition-colors flex items-center gap-1.5 cursor-pointer select-none outline-none ${
                subTab === 'tables'
                  ? 'text-ink-900 dark:text-cream-50'
                  : 'text-ink-600 dark:text-ink-300 hover:text-ink-900 dark:hover:text-white'
              }`}
            >
              {subTab === 'tables' && (
                <GlidingIndicator
                  layoutId="admin-reports-view-pill"
                  className="inset-0 bg-white dark:bg-ink-900 rounded-xl shadow-xs"
                />
              )}
              <TableIcon size={14} className="relative z-10" />
              <span className="relative z-10">Bảng số liệu</span>
            </button>
            <button
              role="tab"
              aria-selected={subTab === 'charts'}
              onClick={() => setSubTab('charts')}
              className={`relative px-3.5 py-1.5 rounded-xl text-xs font-bold transition-colors flex items-center gap-1.5 cursor-pointer select-none outline-none ${
                subTab === 'charts'
                  ? 'text-ink-900 dark:text-cream-50'
                  : 'text-ink-600 dark:text-ink-300 hover:text-ink-900 dark:hover:text-white'
              }`}
            >
              {subTab === 'charts' && (
                <GlidingIndicator
                  layoutId="admin-reports-view-pill"
                  className="inset-0 bg-white dark:bg-ink-900 rounded-xl shadow-xs"
                />
              )}
              <BarChart3 size={14} className="relative z-10" />
              <span className="relative z-10">Biểu đồ trực quan</span>
            </button>
          </div>

          <button
            onClick={() => void loadReportData(true)}
            disabled={loading}
            className="p-2 bg-white dark:bg-ink-900 border border-cream-200 dark:border-ink-800 rounded-xl hover:bg-cream-50 dark:hover:bg-ink-800 text-ink-600 dark:text-ink-300 transition-all cursor-pointer disabled:opacity-50 shadow-2xs"
            title="Làm mới số liệu"
          >
            <RefreshCw size={16} className={loading ? 'animate-spin' : ''} />
          </button>
        </div>
      </div>

      <ReportsKpiGrid
        totalOrders={totalOrders}
        totalCustomers={totalCustomers}
        totalRevenue={totalRevenue}
        averageOrderValue={averageOrderValue}
      />

      {subTab === 'tables' && (
        <ReportsTablesView
          topSellingProducts={topSellingProducts}
          categoryRevenue={categoryRevenue}
          revenueByDate={revenueByDate}
          revenueByMonth={revenueByMonth}
          revenueByYear={revenueByYear}
        />
      )}

      {subTab === 'charts' && chartsData && <ReportsChartsView chartsData={chartsData} />}
    </div>
  );
};
