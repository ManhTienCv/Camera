import React, { useState, useMemo, useEffect } from 'react';
import { Package } from 'lucide-react';
import { useAuth } from '../context/AuthContext';
import type { Page } from '../types';
import { OrderRatingModal } from '../components/OrderRatingModal';
import {
  OrderCard,
  OrderStatusTabs,
  OrderEditAddressModal,
  OrderCancelModal,
  OrderTrackingModal,
  OrderReturnModal,
} from '../components/orders';
import type { EnhancedOrder, OrderJourneyStep } from '../components/orders';
import { useOrdersActions } from '../hooks/useOrdersActions';

export type { EnhancedOrder, OrderJourneyStep };

interface OrdersPageProps {
  onNavigate: (page: Page) => void;
}

export const OrdersPage: React.FC<OrdersPageProps> = ({ onNavigate }) => {
  const { user, openAuthModal } = useAuth();
  const {
    orders,
    orderStatusTab,
    setOrderStatusTab,
    statusCounts,
    trackingOrder,
    setTrackingOrder,
    ratingOrder,
    setRatingOrder,
    editingOrderAddress,
    setEditingOrderAddress,
    cancellingOrder,
    setCancellingOrder,
    returningOrder,
    setReturningOrder,
    payingAgainOrderId,
    confirmingOrderId,
    handleRepurchase,
    handleConfirmPaidOrder,
    handlePayAgain,
    handleSaveOrderAddress,
    handleConfirmCancelOrder,
    handleConfirmReturnOrder,
    handleRatingSuccess,
  } = useOrdersActions(user, onNavigate);

  const [currentPage, setCurrentPage] = useState(1);
  const [itemsPerPage, setItemsPerPage] = useState(5);

  useEffect(() => {
    setCurrentPage(1);
  }, [orderStatusTab]);

  const filteredOrders = useMemo(
    () => orders.filter((o) => o.status === orderStatusTab),
    [orders, orderStatusTab]
  );

  const totalPages = Math.ceil(filteredOrders.length / itemsPerPage);
  const paginatedOrders = useMemo(
    () => filteredOrders.slice((currentPage - 1) * itemsPerPage, currentPage * itemsPerPage),
    [filteredOrders, currentPage, itemsPerPage]
  );

  if (!user) {
    return (
      <div className="w-full max-w-xl mx-auto px-4 py-20 text-center animate-fade-in">
        <div className="w-16 h-16 rounded-3xl bg-accent-50 text-accent-600 flex items-center justify-center mx-auto mb-4 border border-accent-100 shadow-2xs">
          <Package size={32} />
        </div>
        <h2 className="text-2xl font-display font-bold text-ink-900 mb-2">Lịch Sử Đơn Hàng</h2>
        <p className="text-sm text-ink-500 mb-6 max-w-md mx-auto">
          Vui lòng đăng nhập để tra cứu lịch sử mua hàng và hành trình giao hàng của bạn.
        </p>
        <button
          onClick={() => openAuthModal('login')}
          className="btn-accent px-6 py-3 rounded-2xl font-bold text-sm shadow-md cursor-pointer"
        >
          Đăng nhập ngay
        </button>
      </div>
    );
  }

  return (
    <div className="w-full max-w-5xl mx-auto px-4 sm:px-6 py-10 animate-fade-in space-y-8">
      {/* 1. Page Header */}
      <div className="flex items-center gap-3.5">
        <div className="w-11 h-11 rounded-2xl bg-accent-50 text-accent-600 flex items-center justify-center border border-accent-200/80 shadow-2xs">
          <Package size={24} />
        </div>
        <div>
          <h2 className="text-2xl lg:text-3xl font-display font-bold text-ink-900 dark:text-cream-50 tracking-tight">
            Lịch Sử Đơn Hàng & Hành Trình Giao Hàng
          </h2>
          <p className="text-xs text-ink-500 dark:text-ink-400 mt-0.5">
            Theo dõi trạng thái đóng gói, đối tác vận chuyển và lịch sử mua máy ảnh của bạn
          </p>
        </div>
      </div>

      {/* 2. Filter Tabs */}
      <OrderStatusTabs
        activeTab={orderStatusTab}
        counts={statusCounts}
        onSelectTab={(tab) => {
          setOrderStatusTab(tab);
          setCurrentPage(1);
        }}
      />

      {/* 3. Orders List Area */}
      <div className="w-full min-h-[460px] space-y-4">
        <div className="flex items-center justify-between text-xs text-ink-500 dark:text-ink-400 font-medium min-h-[22px]">
          {filteredOrders.length > 0 ? (
            <div>
              Hiển thị <strong className="text-ink-900 dark:text-cream-100">{(currentPage - 1) * itemsPerPage + 1}</strong> -{' '}
              <strong className="text-ink-900 dark:text-cream-100">
                {Math.min(currentPage * itemsPerPage, filteredOrders.length)}
              </strong>{' '}
              trên tổng số <strong className="text-ink-900 dark:text-cream-100">{filteredOrders.length}</strong> đơn hàng
            </div>
          ) : (
            <span className="text-ink-400 dark:text-ink-500">Mục này hiện không có đơn hàng nào</span>
          )}
        </div>

        {filteredOrders.length === 0 ? (
          <div className="w-full bg-white dark:bg-ink-900 p-12 sm:p-16 rounded-3xl border border-cream-200 dark:border-ink-800 text-center space-y-3.5 shadow-2xs transition-colors">
            <div className="w-16 h-16 rounded-3xl bg-cream-100/80 dark:bg-ink-800 text-cream-400 dark:text-ink-500 flex items-center justify-center mx-auto border border-cream-200/60 dark:border-ink-700 shadow-2xs">
              <Package size={32} className="stroke-[1.5]" />
            </div>
            <p className="font-bold text-base text-ink-900 dark:text-cream-100">
              Không có đơn hàng nào trong mục này
            </p>
            <p className="text-xs text-ink-500 dark:text-ink-400 max-w-sm mx-auto">
              Các đơn hàng của bạn sẽ được hiển thị và cập nhật liên tục tại đây khi có giao dịch mới.
            </p>
          </div>
        ) : (
          <>
            <div className="w-full space-y-6">
              {paginatedOrders.map((ord) => (
                <OrderCard
                  key={ord.id}
                  order={ord}
                  payingAgainOrderId={payingAgainOrderId}
                  confirmingOrderId={confirmingOrderId}
                  onNavigate={onNavigate}
                  onPayAgain={(id) => void handlePayAgain(id)}
                  onConfirmPaid={(id) => void handleConfirmPaidOrder(id)}
                  onEditAddress={setEditingOrderAddress}
                  onCancelOrder={setCancellingOrder}
                  onTrackOrder={setTrackingOrder}
                  onReturnOrder={setReturningOrder}
                  onRateOrder={setRatingOrder}
                  onRepurchase={handleRepurchase}
                />
              ))}
            </div>

            {/* Pagination */}
            <div className="mt-8 bg-white dark:bg-ink-900 border border-cream-200 dark:border-ink-800 rounded-2xl p-4 px-6 flex flex-wrap items-center justify-between gap-4 shadow-xs">
              <div className="flex items-center gap-3 text-xs text-ink-600 dark:text-cream-200 font-medium">
                <div>
                  Hiển thị <span className="font-bold text-ink-900 dark:text-cream-100">{(currentPage - 1) * itemsPerPage + 1}</span> -{' '}
                  <span className="font-bold text-ink-900 dark:text-cream-100">
                    {Math.min(currentPage * itemsPerPage, filteredOrders.length)}
                  </span>{' '}
                  trên <span className="font-bold text-ink-900 dark:text-cream-100">{filteredOrders.length}</span> đơn hàng
                </div>

                <div className="flex items-center gap-1.5 border-l border-cream-200 dark:border-ink-800 pl-3">
                  <span className="text-[11px] text-ink-400 dark:text-ink-500">Hiển thị:</span>
                  <select
                    value={itemsPerPage}
                    onChange={(e) => {
                      setItemsPerPage(Number(e.target.value));
                      setCurrentPage(1);
                    }}
                    className="px-2 py-1 bg-white dark:bg-ink-800 border border-cream-200 dark:border-ink-700 rounded-lg text-xs font-bold text-ink-800 dark:text-cream-200 focus:outline-none focus:border-accent-500 cursor-pointer shadow-2xs"
                  >
                    <option value={5}>5 đơn / trang</option>
                    <option value={10}>10 đơn / trang</option>
                    <option value={20}>20 đơn / trang</option>
                  </select>
                </div>
              </div>

              {totalPages > 1 && (
                <div className="flex items-center gap-1.5">
                  <button
                    onClick={() => {
                      setCurrentPage((p) => Math.max(1, p - 1));
                      window.scrollTo({ top: 0, behavior: 'smooth' });
                    }}
                    disabled={currentPage === 1}
                    className="px-3.5 py-1.5 bg-white dark:bg-ink-800 border border-cream-300 dark:border-ink-700 rounded-xl text-xs font-semibold text-ink-700 dark:text-cream-200 hover:bg-cream-100 dark:hover:bg-ink-700 disabled:opacity-40 disabled:cursor-not-allowed transition-all cursor-pointer shadow-2xs"
                  >
                    ‹ Trước
                  </button>

                  {Array.from({ length: totalPages }, (_, i) => i + 1).map((pageNum) => (
                    <button
                      key={pageNum}
                      onClick={() => {
                        setCurrentPage(pageNum);
                        window.scrollTo({ top: 0, behavior: 'smooth' });
                      }}
                      className={`w-8 h-8 rounded-xl text-xs font-bold transition-all cursor-pointer ${
                        currentPage === pageNum
                          ? 'bg-ink-900 dark:bg-accent-500 text-white shadow-xs'
                          : 'bg-white dark:bg-ink-800 text-ink-700 dark:text-cream-200 border border-cream-300 dark:border-ink-700 hover:bg-cream-100 dark:hover:bg-ink-700'
                      }`}
                    >
                      {pageNum}
                    </button>
                  ))}

                  <button
                    onClick={() => {
                      setCurrentPage((p) => Math.min(totalPages, p + 1));
                      window.scrollTo({ top: 0, behavior: 'smooth' });
                    }}
                    disabled={currentPage === totalPages}
                    className="px-3.5 py-1.5 bg-white dark:bg-ink-800 border border-cream-300 dark:border-ink-700 rounded-xl text-xs font-semibold text-ink-700 dark:text-cream-200 hover:bg-cream-100 dark:hover:bg-ink-700 disabled:opacity-40 disabled:cursor-not-allowed transition-all cursor-pointer shadow-2xs"
                  >
                    Sau ›
                  </button>
                </div>
              )}
            </div>
          </>
        )}
      </div>

      {/* 4. Modals */}
      <OrderEditAddressModal
        order={editingOrderAddress}
        onClose={() => setEditingOrderAddress(null)}
        onSave={handleSaveOrderAddress}
      />

      <OrderCancelModal
        order={cancellingOrder}
        defaultAccountHolder={user?.fullName || ''}
        onClose={() => setCancellingOrder(null)}
        onConfirm={handleConfirmCancelOrder}
      />

      <OrderTrackingModal order={trackingOrder} onClose={() => setTrackingOrder(null)} />

      {ratingOrder && (
        <OrderRatingModal
          isOpen={true}
          order={ratingOrder}
          orderCode={ratingOrder.order_code}
          items={ratingOrder.items}
          existingReview={ratingOrder.review}
          onClose={() => setRatingOrder(null)}
          onSuccess={handleRatingSuccess}
        />
      )}

      <OrderReturnModal
        order={returningOrder}
        defaultAccountHolder={user?.fullName || ''}
        onClose={() => setReturningOrder(null)}
        onConfirm={handleConfirmReturnOrder}
      />
    </div>
  );
};
