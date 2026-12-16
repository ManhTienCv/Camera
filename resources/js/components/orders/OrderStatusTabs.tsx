import React from 'react';
import type { OrderStatusTab } from './orderStatusHelpers';

interface OrderStatusTabsProps {
  activeTab: OrderStatusTab;
  counts: Record<OrderStatusTab, number>;
  onSelectTab: (tab: OrderStatusTab) => void;
}

export const OrderStatusTabs: React.FC<OrderStatusTabsProps> = ({
  activeTab,
  counts,
  onSelectTab,
}) => {
  const tabs: Array<{ id: OrderStatusTab; label: string }> = [
    { id: 'pending', label: `Chờ đóng gói (${counts.pending})` },
    { id: 'unpaid', label: `Chờ thanh toán (${counts.unpaid})` },
    { id: 'shipping', label: `Đang giao hàng (${counts.shipping})` },
    { id: 'delivered', label: `Đã nhận hàng (${counts.delivered})` },
    { id: 'refund_pending', label: `Trả hàng / Hoàn tiền (${counts.refund_pending})` },
    { id: 'cancelled', label: `Đã hủy (${counts.cancelled})` },
  ];

  return (
    <div className="flex flex-wrap items-center gap-2 pb-1 relative">
      {tabs.map((tab) => {
        const isActive = activeTab === tab.id;
        return (
          <button
            key={tab.id}
            onClick={() => onSelectTab(tab.id)}
            className={`px-4 sm:px-5 py-2.5 rounded-full text-xs font-bold transition-colors duration-150 cursor-pointer border select-none ${
              isActive
                ? 'bg-ink-900 dark:bg-accent-500 border-ink-900 dark:border-accent-500 text-white shadow-xs'
                : 'bg-white dark:bg-ink-900 border-cream-200 dark:border-ink-800 text-ink-700 dark:text-cream-200 hover:border-cream-300 dark:hover:border-ink-700 hover:bg-cream-50/80 dark:hover:bg-ink-800 shadow-2xs'
            }`}
          >
            <span>{tab.label}</span>
          </button>
        );
      })}
    </div>
  );
};
