import React, { useState, useEffect, useCallback } from 'react';
import { Receipt, RotateCcw, ShieldCheck, TrendingUp } from 'lucide-react';
import { api } from '../../lib/api';
import { useToast } from '../../context/ToastContext';
import { GlidingIndicator } from '../ui/GlidingIndicator';
import type {
  FinanceSummaryData,
  FinanceTransactionsData,
  FinanceTransactionItem,
  FinanceFilterParams,
} from '../../types';
import { STATUS_CONFIG, type ReconcilingItemState } from './finance/financeConfig';
import { FinanceFilterBar } from './finance/FinanceFilterBar';
import { FinanceSummaryView } from './finance/FinanceSummaryView';
import { FinanceTransactionsView } from './finance/FinanceTransactionsView';
import { FinanceReconcileModal } from './finance/FinanceReconcileModal';

const EMPTY_FINANCE_FILTERS: FinanceFilterParams = {
  search: '',
  date_from: '',
  date_to: '',
  min_amount: '',
  max_amount: '',
  gateway: '',
  payment_status: '',
  sort: 'newest',
  page: 1,
};

export const AdminFinanceTab: React.FC = () => {
  const toast = useToast();
  const [subTab, setSubTab] = useState<'summary' | 'transactions'>('summary');
  const [loadingSummary, setLoadingSummary] = useState(true);
  const [loadingTransactions, setLoadingTransactions] = useState(false);
  const [isUpdatingStatus, setIsUpdatingStatus] = useState(false);
  const [summaryData, setSummaryData] = useState<FinanceSummaryData | null>(null);
  const [transactionsData, setTransactionsData] = useState<FinanceTransactionsData | null>(null);
  const [filters, setFilters] = useState<FinanceFilterParams>(EMPTY_FINANCE_FILTERS);
  const [reconcilingItem, setReconcilingItem] = useState<ReconcilingItemState | null>(null);

  const fetchSummary = useCallback(
    async (customFilters?: FinanceFilterParams) => {
      setLoadingSummary(true);
      try {
        const res = await api.getAdminFinanceSummary(customFilters || filters);
        setSummaryData(res);
      } catch (err: unknown) {
        console.error('Lỗi tải thống kê tài chính:', err);
        toast.error('Không thể tải số liệu thống kê tài chính.');
      } finally {
        setLoadingSummary(false);
      }
    },
    [filters, toast]
  );

  const fetchTransactions = useCallback(
    async (customFilters?: FinanceFilterParams) => {
      setLoadingTransactions(true);
      try {
        const res = await api.getAdminFinanceTransactions(customFilters || filters);
        setTransactionsData(res);
      } catch (err: unknown) {
        console.error('Lỗi tải danh sách giao dịch:', err);
        toast.error('Không thể tải danh sách giao dịch.');
      } finally {
        setLoadingTransactions(false);
      }
    },
    [filters, toast]
  );

  useEffect(() => {
    void fetchSummary();
    void fetchTransactions();
  }, []);

  const handleApplyFilter = (e?: React.FormEvent) => {
    if (e) e.preventDefault();
    const updated = { ...filters, page: 1 };
    setFilters(updated);
    if (subTab === 'summary') {
      void fetchSummary(updated);
    } else {
      void fetchTransactions(updated);
    }
  };

  const handleResetFilter = () => {
    setFilters(EMPTY_FINANCE_FILTERS);
    void fetchSummary(EMPTY_FINANCE_FILTERS);
    void fetchTransactions(EMPTY_FINANCE_FILTERS);
  };

  const handlePageChange = (newPage: number) => {
    const updated = { ...filters, page: newPage };
    setFilters(updated);
    void fetchTransactions(updated);
  };

  const handleSortChange = (sort: string) => {
    const updated = { ...filters, sort, page: 1 };
    setFilters(updated);
    void fetchTransactions(updated);
  };

  const handleOpenReconcile = (order: FinanceTransactionItem, allowedTransitions: string[]) => {
    const targets = allowedTransitions.filter((t) => t !== order.payment_status);
    if (targets.length === 0) return;
    setReconcilingItem({
      order,
      availableTargets: targets,
      selectedTarget: targets.includes('paid') ? 'paid' : targets[0],
    });
  };

  const handleConfirmReconciliation = async () => {
    if (!reconcilingItem || !reconcilingItem.selectedTarget) return;
    setIsUpdatingStatus(true);
    const { order, selectedTarget } = reconcilingItem;

    try {
      await api.updateAdminFinanceStatus(order.id, {
        payment_status: selectedTarget,
        current_payment_status: order.payment_status,
        current_order_status: order.order_status || order.status,
        current_payment_id: order.payment_id || 0,
      });

      toast.success(
        `Đã cập nhật đối soát đơn #${order.order_code || order.id} thành "${
          STATUS_CONFIG[selectedTarget]?.label || selectedTarget
        }".`
      );
      setReconcilingItem(null);
      void fetchSummary();
      void fetchTransactions();
    } catch (err: unknown) {
      console.error('Lỗi cập nhật COD:', err);
      const message = err instanceof Error ? err.message : 'Không thể cập nhật trạng thái thanh toán.';
      toast.error(message);
    } finally {
      setIsUpdatingStatus(false);
    }
  };

  return (
    <div className="space-y-6 animate-fade-in">
      <div className="flex flex-col sm:flex-row sm:items-center sm:justify-between gap-4 bg-white dark:bg-ink-900 p-6 rounded-3xl border border-cream-200 dark:border-ink-800 shadow-xs">
        <div>
          <div className="flex items-center gap-2 mb-1.5">
            <span className="px-3 py-0.5 rounded-full text-[11px] font-bold tracking-wide uppercase bg-accent-100 dark:bg-accent-950/60 text-accent-700 dark:text-accent-400 border border-accent-200 dark:border-accent-800/80 flex items-center gap-1.5">
              <ShieldCheck size={13} />
              Quản trị Tài chính
            </span>
          </div>
          <h2 className="text-2xl font-display font-bold text-ink-900 dark:text-cream-50 leading-tight">
            Thống Kê Tài Chính & Đối Soát Giao Dịch
          </h2>
          <p className="text-xs text-ink-500 dark:text-ink-400 mt-1">
            Theo dõi dòng tiền, thống kê doanh số theo cổng thanh toán và quản lý đối soát đơn hàng.
          </p>
        </div>

        <div className="flex items-center gap-2">
          <div
            className="relative bg-cream-100 dark:bg-ink-950 p-1.5 rounded-2xl flex items-center gap-1 border border-cream-200 dark:border-ink-800"
            role="tablist"
            aria-label="Phân hệ tài chính"
          >
            <button
              role="tab"
              aria-selected={subTab === 'summary'}
              onClick={() => setSubTab('summary')}
              className={`relative px-4 py-2 rounded-xl text-xs font-bold transition-colors flex items-center gap-2 cursor-pointer select-none outline-none ${
                subTab === 'summary'
                  ? 'text-white'
                  : 'text-ink-600 dark:text-cream-300 hover:text-ink-900 dark:hover:text-cream-100'
              }`}
            >
              {subTab === 'summary' && (
                <GlidingIndicator
                  layoutId="admin-finance-subtab-pill"
                  className="inset-0 bg-accent-500 rounded-xl shadow-xs"
                />
              )}
              <TrendingUp size={15} className="relative z-10" />
              <span className="relative z-10">Thống kê tổng quan</span>
            </button>
            <button
              role="tab"
              aria-selected={subTab === 'transactions'}
              onClick={() => setSubTab('transactions')}
              className={`relative px-4 py-2 rounded-xl text-xs font-bold transition-colors flex items-center gap-2 cursor-pointer select-none outline-none ${
                subTab === 'transactions'
                  ? 'text-white'
                  : 'text-ink-600 dark:text-cream-300 hover:text-ink-900 dark:hover:text-cream-100'
              }`}
            >
              {subTab === 'transactions' && (
                <GlidingIndicator
                  layoutId="admin-finance-subtab-pill"
                  className="inset-0 bg-accent-500 rounded-xl shadow-xs"
                />
              )}
              <Receipt size={15} className="relative z-10" />
              <span className="relative z-10">Chi tiết giao dịch & COD</span>
            </button>
          </div>

          <button
            onClick={() => {
              api.clearCache();
              if (subTab === 'summary') void fetchSummary();
              else void fetchTransactions();
            }}
            className="w-10 h-10 flex items-center justify-center rounded-2xl bg-cream-100 dark:bg-ink-800 hover:bg-cream-200 dark:hover:bg-ink-700 text-ink-600 dark:text-cream-200 transition-colors cursor-pointer border border-cream-200 dark:border-ink-700 shadow-2xs"
            title="Làm mới dữ liệu"
          >
            <RotateCcw size={16} className={loadingSummary || loadingTransactions ? 'animate-spin' : ''} />
          </button>
        </div>
      </div>

      <FinanceFilterBar
        filters={filters}
        onChangeFilters={setFilters}
        onApply={handleApplyFilter}
        onReset={handleResetFilter}
      />

      {subTab === 'summary' && <FinanceSummaryView summaryData={summaryData} loading={loadingSummary} />}

      {subTab === 'transactions' && (
        <FinanceTransactionsView
          transactionsData={transactionsData}
          loading={loadingTransactions}
          sortValue={filters.sort || 'newest'}
          onSortChange={handleSortChange}
          onPageChange={handlePageChange}
          onOpenReconcile={handleOpenReconcile}
        />
      )}

      <FinanceReconcileModal
        reconcilingItem={reconcilingItem}
        isUpdating={isUpdatingStatus}
        onSelectTarget={(targetKey) =>
          setReconcilingItem((prev) => (prev ? { ...prev, selectedTarget: targetKey } : null))
        }
        onConfirm={handleConfirmReconciliation}
        onClose={() => setReconcilingItem(null)}
      />
    </div>
  );
};
