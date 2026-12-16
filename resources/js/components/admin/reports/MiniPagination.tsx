import React from 'react';
import { ChevronLeft, ChevronRight } from 'lucide-react';

export interface MiniPaginationProps {
  currentPage: number;
  totalPages: number;
  totalItems: number;
  pageSize: number;
  itemName?: string;
  onPageChange: (page: number) => void;
}

type PaginationItem =
  | { type: 'page'; page: number }
  | { type: 'ellipsis'; jumpTo: number };

/**
 * Chuẩn hóa dữ liệu mảng hoặc map từ Backend sang mảng có kiểu T tường minh
 */
export function toTypedArray<T>(raw: T[] | Record<string, T> | null | undefined): T[] {
  if (!raw) return [];
  if (Array.isArray(raw)) return raw;
  return Object.values<T>(raw);
}

const getPaginationItems = (currentPage: number, totalPages: number): PaginationItem[] => {
  if (totalPages <= 3) {
    return Array.from({ length: totalPages }, (_, i) => ({ type: 'page', page: i + 1 }));
  }

  const items: PaginationItem[] = [];
  items.push({ type: 'page', page: 1 });

  if (currentPage <= 2) {
    items.push({ type: 'page', page: 2 });
    if (totalPages > 2) {
      const jumpTo = Math.min(totalPages - 1, Math.ceil((2 + totalPages) / 2));
      items.push({ type: 'ellipsis', jumpTo });
      items.push({ type: 'page', page: totalPages });
    }
    return items;
  }

  if (currentPage >= totalPages - 1) {
    const jumpTo = Math.max(2, Math.floor((1 + totalPages - 1) / 2));
    items.push({ type: 'ellipsis', jumpTo });
    items.push({ type: 'page', page: totalPages - 1 });
    items.push({ type: 'page', page: totalPages });
    return items;
  }

  const jumpLeft = Math.max(2, Math.floor((1 + currentPage) / 2));
  items.push({ type: 'ellipsis', jumpTo: jumpLeft });
  items.push({ type: 'page', page: currentPage });
  const jumpRight = Math.min(totalPages - 1, Math.ceil((currentPage + totalPages) / 2));
  items.push({ type: 'ellipsis', jumpTo: jumpRight });
  items.push({ type: 'page', page: totalPages });

  return items;
};

export const MiniPagination: React.FC<MiniPaginationProps> = ({
  currentPage,
  totalPages,
  totalItems,
  pageSize,
  itemName = 'mục',
  onPageChange,
}) => {
  if (totalItems === 0) return null;

  const startIdx = (currentPage - 1) * pageSize + 1;
  const endIdx = Math.min(currentPage * pageSize, totalItems);
  const paginationItems = getPaginationItems(currentPage, totalPages);

  return (
    <div className="px-5 py-3 border-t border-cream-100 dark:border-ink-800 flex flex-col sm:flex-row sm:items-center sm:justify-between gap-2.5 bg-cream-50/40 dark:bg-ink-950/40 text-xs">
      <div className="text-ink-500 dark:text-ink-400 font-medium">
        Hiển thị <span className="font-semibold text-ink-800 dark:text-cream-200">{startIdx} - {endIdx}</span> trên{' '}
        <span className="font-semibold text-ink-800 dark:text-cream-200">{totalItems}</span> {itemName}
        {totalPages > 1 && (
          <span className="ml-1.5 text-ink-400 dark:text-ink-500">
            (Trang {currentPage}/{totalPages})
          </span>
        )}
      </div>

      {totalPages > 1 ? (
        <div className="flex items-center gap-1 self-end sm:self-auto">
          <button
            type="button"
            onClick={() => onPageChange(Math.max(1, currentPage - 1))}
            disabled={currentPage <= 1}
            className="p-1 rounded-lg border border-cream-200 dark:border-ink-700 bg-white dark:bg-ink-900 text-ink-600 dark:text-cream-200 hover:bg-cream-100 dark:hover:bg-ink-800 disabled:opacity-30 disabled:cursor-not-allowed cursor-pointer transition-colors shadow-2xs"
            title="Trang trước"
          >
            <ChevronLeft size={14} />
          </button>

          {paginationItems.map((item, idx) => {
            if (item.type === 'ellipsis') {
              return (
                <button
                  key={`ellipsis-${idx}`}
                  type="button"
                  onClick={() => onPageChange(item.jumpTo)}
                  className="min-w-[24px] h-6 px-1 rounded-lg text-xs font-bold text-ink-400 dark:text-ink-500 hover:text-accent-600 dark:hover:text-accent-400 hover:bg-cream-100 dark:hover:bg-ink-800 transition-colors cursor-pointer select-none font-mono"
                  title={`Chuyển đến trang ${item.jumpTo}`}
                >
                  ...
                </button>
              );
            }

            const isActive = item.page === currentPage;
            return (
              <button
                key={item.page}
                type="button"
                onClick={() => onPageChange(item.page)}
                className={`min-w-[26px] h-6 px-1.5 rounded-lg text-xs font-bold transition-all cursor-pointer font-mono ${
                  isActive
                    ? 'bg-accent-500 text-white shadow-2xs'
                    : 'border border-cream-200 dark:border-ink-700 bg-white dark:bg-ink-900 text-ink-600 dark:text-cream-200 hover:bg-cream-100 dark:hover:bg-ink-800'
                }`}
              >
                {item.page}
              </button>
            );
          })}

          <button
            type="button"
            onClick={() => onPageChange(Math.min(totalPages, currentPage + 1))}
            disabled={currentPage >= totalPages}
            className="p-1 rounded-lg border border-cream-200 dark:border-ink-700 bg-white dark:bg-ink-900 text-ink-600 dark:text-cream-200 hover:bg-cream-100 dark:hover:bg-ink-800 disabled:opacity-30 disabled:cursor-not-allowed cursor-pointer transition-colors shadow-2xs"
            title="Trang sau"
          >
            <ChevronRight size={14} />
          </button>
        </div>
      ) : (
        <span className="text-[11px] text-ink-400 dark:text-ink-500 font-medium">
          Đã hiển thị toàn bộ {totalItems} {itemName}
        </span>
      )}
    </div>
  );
};
