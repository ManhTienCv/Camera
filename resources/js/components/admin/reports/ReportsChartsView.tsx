import React from 'react';
import { CreditCard } from 'lucide-react';
import { formatCurrency } from '../../../lib/utils';
import type { ReportChartsData } from '../../../types';

interface ReportsChartsViewProps {
  chartsData: ReportChartsData;
}

export const ReportsChartsView: React.FC<ReportsChartsViewProps> = ({ chartsData }) => {
  const maxCatRev = Math.max(...chartsData.catRevenue, 1);
  const maxDateVal = Math.max(...chartsData.revDateData, 1);
  const maxMonthVal = Math.max(...chartsData.revMonthData, 1);
  const maxYearRev = Math.max(...chartsData.revYearData, 1);
  const totalMethodRevenue = chartsData.paymentMethodRevenue.reduce((a, b) => a + Number(b || 0), 0);

  return (
    <div className="space-y-6">
      <div className="grid grid-cols-1 lg:grid-cols-2 gap-6">
        {/* Chart 1: Doanh thu theo danh mục */}
        <div className="bg-white dark:bg-ink-900 p-6 rounded-3xl border border-cream-200 dark:border-ink-800 shadow-2xs space-y-4">
          <div className="flex items-center justify-between">
            <div>
              <h4 className="font-bold text-base text-ink-900 dark:text-cream-50">1. Doanh thu theo danh mục</h4>
              <p className="text-xs text-ink-500 dark:text-ink-400 mt-0.5">
                Tỷ trọng doanh số từng phân khúc sản phẩm
              </p>
            </div>
            <span className="text-xs text-ink-400 dark:text-ink-500 font-medium">Biểu đồ cột ngang</span>
          </div>
          <div className="space-y-3 pt-2">
            {chartsData.catLabels.map((lbl, idx) => {
              const rev = Number(chartsData.catRevenue[idx] || 0);
              const pct = Math.round((rev / maxCatRev) * 100);
              return (
                <div key={idx} className="space-y-1">
                  <div className="flex justify-between text-xs font-semibold">
                    <span className="text-ink-800 dark:text-ink-200 truncate max-w-[200px]">{lbl}</span>
                    <span className="text-accent-600 dark:text-accent-400 font-mono">{formatCurrency(rev)}</span>
                  </div>
                  <div className="w-full h-3 bg-cream-100 dark:bg-ink-800 rounded-full overflow-hidden">
                    <div
                      className="h-full bg-accent-500 dark:bg-accent-400 rounded-full transition-all duration-500"
                      style={{ width: `${pct}%` }}
                    />
                  </div>
                </div>
              );
            })}
          </div>
        </div>

        {/* Chart 2: Doanh thu 30 ngày gần nhất (giữ nguyên h-full justify-end cho chiều cao thanh cột) */}
        <div className="bg-white dark:bg-ink-900 p-6 rounded-3xl border border-cream-200 dark:border-ink-800 shadow-2xs space-y-4">
          <div className="flex items-center justify-between">
            <div>
              <h4 className="font-bold text-base text-ink-900 dark:text-cream-50">2. Doanh thu 30 ngày gần nhất</h4>
              <p className="text-xs text-ink-500 dark:text-ink-400 mt-0.5">
                Biểu đồ xung nhịp kinh doanh theo ngày
              </p>
            </div>
            <span className="text-xs text-ink-400 dark:text-ink-500 font-medium">Xu hướng 30 ngày</span>
          </div>
          <div className="h-48 flex items-end gap-1 pt-6 px-1 border-b border-cream-200 dark:border-ink-800">
            {chartsData.revDateData.map((val, idx) => {
              const numericVal = Number(val || 0);
              const hPct = Math.max(Math.round((numericVal / maxDateVal) * 100), 4);
              return (
                <div
                  key={idx}
                  className="flex-1 h-full flex flex-col items-center justify-end group relative cursor-pointer"
                >
                  <div className="absolute bottom-full mb-2 hidden group-hover:block bg-ink-900 dark:bg-ink-800 text-white text-[10px] py-1 px-2.5 rounded-lg whitespace-nowrap z-20 shadow-lg pointer-events-none border border-ink-700">
                    <p className="font-bold text-cream-100">Ngày {chartsData.revDateLabels[idx]}</p>
                    <p className="text-emerald-400 font-mono">{formatCurrency(numericVal)}</p>
                  </div>
                  <div
                    className="w-full bg-blue-400 hover:bg-blue-600 dark:bg-blue-500 dark:hover:bg-blue-400 rounded-t-sm transition-all"
                    style={{ height: `${hPct}%` }}
                  />
                </div>
              );
            })}
          </div>
          <div className="flex justify-between text-[11px] text-ink-400 dark:text-ink-500 font-mono">
            <span>{chartsData.revDateLabels[0]}</span>
            <span>{chartsData.revDateLabels[Math.floor(chartsData.revDateLabels.length / 2)]}</span>
            <span>{chartsData.revDateLabels[chartsData.revDateLabels.length - 1]}</span>
          </div>
        </div>

        {/* Chart 3: Doanh thu theo tháng 12 tháng (giữ nguyên h-full justify-end cho chiều cao thanh cột) */}
        <div className="bg-white dark:bg-ink-900 p-6 rounded-3xl border border-cream-200 dark:border-ink-800 shadow-2xs space-y-4">
          <div className="flex items-center justify-between">
            <div>
              <h4 className="font-bold text-base text-ink-900 dark:text-cream-50">
                3. Doanh thu theo tháng (12 tháng)
              </h4>
              <p className="text-xs text-ink-500 dark:text-ink-400 mt-0.5">
                Tiến trình tăng trưởng doanh số theo tháng
              </p>
            </div>
            <span className="text-xs text-ink-400 dark:text-ink-500 font-medium">Chu kỳ tháng</span>
          </div>
          <div className="h-48 flex items-end gap-2 pt-6 px-1 border-b border-cream-200 dark:border-ink-800">
            {chartsData.revMonthData.map((val, idx) => {
              const numericVal = Number(val || 0);
              const hPct = Math.max(Math.round((numericVal / maxMonthVal) * 100), 4);
              return (
                <div
                  key={idx}
                  className="flex-1 h-full flex flex-col items-center justify-end group relative cursor-pointer"
                >
                  <div className="absolute bottom-full mb-2 hidden group-hover:block bg-ink-900 dark:bg-ink-800 text-white text-[10px] py-1 px-2.5 rounded-lg whitespace-nowrap z-20 shadow-lg pointer-events-none border border-ink-700">
                    <p className="font-bold text-cream-100">Tháng {chartsData.revMonthLabels[idx]}</p>
                    <p className="text-emerald-400 font-mono">{formatCurrency(numericVal)}</p>
                  </div>
                  <div
                    className="w-full bg-emerald-400 hover:bg-emerald-600 dark:bg-emerald-500 dark:hover:bg-emerald-400 rounded-t-md transition-all"
                    style={{ height: `${hPct}%` }}
                  />
                </div>
              );
            })}
          </div>
          <div className="flex justify-between text-[11px] text-ink-400 dark:text-ink-500 font-mono">
            <span>{chartsData.revMonthLabels[0]}</span>
            <span>{chartsData.revMonthLabels[chartsData.revMonthLabels.length - 1]}</span>
          </div>
        </div>

        {/* Chart 4: Doanh thu theo năm */}
        <div className="bg-white dark:bg-ink-900 p-6 rounded-3xl border border-cream-200 dark:border-ink-800 shadow-2xs space-y-4">
          <div className="flex items-center justify-between">
            <div>
              <h4 className="font-bold text-base text-ink-900 dark:text-cream-50">4. Doanh thu theo từng năm</h4>
              <p className="text-xs text-ink-500 dark:text-ink-400 mt-0.5">
                So sánh tổng kết quy mô tài chính qua các năm
              </p>
            </div>
            <span className="text-xs text-ink-400 dark:text-ink-500 font-medium">Quy mô năm</span>
          </div>
          <div className="space-y-3 pt-2">
            {chartsData.revYearLabels.map((lbl, idx) => {
              const rev = Number(chartsData.revYearData[idx] || 0);
              const pct = Math.round((rev / maxYearRev) * 100);
              return (
                <div key={idx} className="space-y-1">
                  <div className="flex justify-between text-xs font-semibold">
                    <span className="text-ink-900 dark:text-cream-50 font-bold">Năm {lbl}</span>
                    <span className="text-emerald-600 dark:text-emerald-400 font-mono">{formatCurrency(rev)}</span>
                  </div>
                  <div className="w-full h-3 bg-cream-100 dark:bg-ink-800 rounded-full overflow-hidden">
                    <div
                      className="h-full bg-purple-500 dark:bg-purple-400 rounded-full transition-all duration-500"
                      style={{ width: `${pct}%` }}
                    />
                  </div>
                </div>
              );
            })}
          </div>
        </div>
      </div>

      {/* Chart 5: Doanh thu theo phương thức thanh toán */}
      <div className="bg-white dark:bg-ink-900 p-6 rounded-3xl border border-cream-200 dark:border-ink-800 shadow-2xs space-y-4">
        <div className="flex items-center justify-between">
          <div>
            <h4 className="font-bold text-base text-ink-900 dark:text-cream-50">
              5. Doanh thu theo phương thức thanh toán (MoMo vs COD vs VietQR)
            </h4>
            <p className="text-xs text-ink-500 dark:text-ink-400 mt-0.5">
              Tỷ trọng đóng góp dòng tiền của từng cổng thanh toán
            </p>
          </div>
          <CreditCard size={20} className="text-accent-500 dark:text-accent-400" />
        </div>

        <div className="grid grid-cols-1 md:grid-cols-3 gap-4 pt-2">
          {chartsData.paymentMethodLabels.map((method, idx) => {
            const rev = Number(chartsData.paymentMethodRevenue[idx] || 0);
            const pct = totalMethodRevenue > 0 ? Math.round((rev / totalMethodRevenue) * 100) : 0;
            const isMomo = method.toLowerCase().includes('momo');
            const isCod = method.toLowerCase().includes('tiền mặt') || method.toLowerCase().includes('cod');

            return (
              <div
                key={idx}
                className={`p-4 rounded-2xl border transition-all ${
                  isMomo
                    ? 'bg-pink-50/50 dark:bg-pink-950/20 border-pink-200 dark:border-pink-900/40'
                    : isCod
                    ? 'bg-amber-50/50 dark:bg-amber-950/20 border-amber-200 dark:border-amber-900/40'
                    : 'bg-blue-50/50 dark:bg-blue-950/20 border-blue-200 dark:border-blue-900/40'
                }`}
              >
                <div className="flex items-center justify-between">
                  <span className="font-bold text-xs text-ink-800 dark:text-cream-100">{method}</span>
                  <span className="px-2 py-0.5 rounded-full text-[10px] font-bold bg-white dark:bg-ink-800 text-ink-800 dark:text-ink-200 shadow-2xs font-mono">
                    {pct}%
                  </span>
                </div>
                <p className="text-lg font-bold text-ink-900 dark:text-cream-50 mt-2 font-mono">
                  {formatCurrency(rev)}
                </p>
                <div className="w-full h-1.5 bg-white/80 dark:bg-ink-800 rounded-full overflow-hidden mt-2">
                  <div
                    className={`h-full ${isMomo ? 'bg-pink-500' : isCod ? 'bg-amber-500' : 'bg-blue-500'}`}
                    style={{ width: `${pct}%` }}
                  />
                </div>
              </div>
            );
          })}
        </div>
      </div>
    </div>
  );
};
