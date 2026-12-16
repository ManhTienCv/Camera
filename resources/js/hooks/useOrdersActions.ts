import { useState, useEffect, useMemo } from 'react';
import { api } from '../lib/api';
import { useToast } from '../context/ToastContext';
import type { Page, User } from '../types';
import {
  computeOrderStatusCounts,
  mapApiOrderToEnhanced,
  type EnhancedOrder,
  type OrderStatusTab,
} from '../components/orders';

export interface CancelOrderPayload {
  order: EnhancedOrder;
  finalReason: string;
  isPaidOnline: boolean;
  refundBankName: string;
  refundAccountNumber: string;
  refundAccountHolder: string;
}

export interface ReturnOrderPayload {
  order: EnhancedOrder;
  reason: string;
  bankName: string;
  accountNumber: string;
  accountHolder: string;
}

export function useOrdersActions(user: User | null, onNavigate: (page: Page) => void) {
  const toast = useToast();
  const [orderStatusTab, setOrderStatusTab] = useState<OrderStatusTab>('pending');
  const [orders, setOrders] = useState<EnhancedOrder[]>([]);
  const [loadingOrders, setLoadingOrders] = useState(true);
  const [refreshKey, setRefreshKey] = useState(0);

  // Active modals
  const [trackingOrder, setTrackingOrder] = useState<EnhancedOrder | null>(null);
  const [ratingOrder, setRatingOrder] = useState<EnhancedOrder | null>(null);
  const [editingOrderAddress, setEditingOrderAddress] = useState<EnhancedOrder | null>(null);
  const [cancellingOrder, setCancellingOrder] = useState<EnhancedOrder | null>(null);
  const [returningOrder, setReturningOrder] = useState<EnhancedOrder | null>(null);

  // Action loading states
  const [payingAgainOrderId, setPayingAgainOrderId] = useState<string | null>(null);
  const [confirmingOrderId, setConfirmingOrderId] = useState<string | null>(null);

  // Lắng nghe tham số ?momo_failed=1 khi quay về từ MoMo
  useEffect(() => {
    const params = new URLSearchParams(window.location.search);
    if (params.get('momo_failed') === '1') {
      toast.warning(
        'Giao dịch MoMo bị hủy hoặc chưa hoàn tất. Bạn có thể nhấn "Thanh toán lại MoMo" để thử lại.'
      );
      window.history.replaceState(null, '', '/orders');
    }
  }, []);

  // Tải đơn hàng thực tế từ Backend
  useEffect(() => {
    if (!user) {
      setOrders([]);
      setLoadingOrders(false);
      return;
    }

    let isActive = true;
    setLoadingOrders(true);
    api
      .getMyOrders()
      .then((realOrders) => {
        if (!isActive) return;
        if (realOrders && realOrders.length > 0) {
          setOrders(realOrders.map((o) => mapApiOrderToEnhanced(o, user)));
        } else {
          setOrders([]);
        }
      })
      .catch(() => {
        if (isActive) setOrders([]);
      })
      .finally(() => {
        if (isActive) setLoadingOrders(false);
      });

    return () => {
      isActive = false;
    };
  }, [user, refreshKey]);

  // Khóa cuộn nền khi mở modal
  useEffect(() => {
    if (trackingOrder || editingOrderAddress || cancellingOrder || returningOrder) {
      document.body.style.overflow = 'hidden';
    } else {
      document.body.style.overflow = '';
    }
    return () => {
      document.body.style.overflow = '';
    };
  }, [trackingOrder, editingOrderAddress, cancellingOrder, returningOrder]);

  // Đồng bộ khi đánh giá sản phẩm được cập nhật
  useEffect(() => {
    const handleSync = () => setRefreshKey((k) => k + 1);
    window.addEventListener('camerahub_reviews_updated', handleSync);
    return () => window.removeEventListener('camerahub_reviews_updated', handleSync);
  }, []);

  const statusCounts = useMemo(() => computeOrderStatusCounts(orders), [orders]);

  const handleRepurchase = (order: EnhancedOrder) => {
    toast.success(`Đã thêm ${order.items.length} sản phẩm từ đơn ${order.order_code} vào giỏ hàng!`);
    onNavigate({ name: 'cart' });
  };

  const handleConfirmPaidOrder = async (orderId: string) => {
    setConfirmingOrderId(orderId);
    try {
      toast.info('Đang kiểm tra trạng thái và gửi thông báo đối soát...');
      const res = await api.notifyTransfer(orderId);
      if (res && res.already_paid) {
        toast.success(res.message || 'Đơn hàng của bạn đã được xác nhận thanh toán!');
        setRefreshKey((k) => k + 1);
      } else if (res && res.order) {
        toast.info(
          res.message || 'Đã ghi nhận thông báo chuyển khoản! Đơn hàng đang chờ đối soát xác nhận thanh toán.'
        );
        setRefreshKey((k) => k + 1);
      } else {
        toast.warning('Chưa thể kiểm tra trạng thái đơn hàng, vui lòng thử lại.');
      }
    } catch (err: unknown) {
      const msg = err instanceof Error ? err.message : 'Lỗi khi gửi thông báo đối soát thanh toán.';
      toast.error(msg);
    } finally {
      setConfirmingOrderId(null);
    }
  };

  const handlePayAgain = async (orderId: string) => {
    setPayingAgainOrderId(orderId);
    try {
      toast.info('Đang chuyển hướng sang cổng thanh toán MoMo Sandbox...');
      const res = await api.payAgainMomo(orderId);
      if (res.success && res.payUrl) {
        window.location.href = res.payUrl;
      } else {
        toast.error('Không thể mở lại cổng MoMo.');
      }
    } catch (err: unknown) {
      const msg = err instanceof Error ? err.message : 'Lỗi khi gọi cổng MoMo.';
      toast.error(msg);
    } finally {
      setPayingAgainOrderId(null);
    }
  };

  const handleSaveOrderAddress = (orderId: string, newAddress: string) => {
    setOrders((prev) => prev.map((o) => (o.id === orderId ? { ...o, shippingAddress: newAddress } : o)));
    toast.success('Cập nhật địa chỉ nhận hàng thành công!');
    setEditingOrderAddress(null);
  };

  const handleConfirmCancelOrder = async ({
    order,
    finalReason,
    isPaidOnline,
    refundBankName,
    refundAccountNumber,
    refundAccountHolder,
  }: CancelOrderPayload) => {
    if (isPaidOnline) {
      if (!refundBankName.trim()) {
        toast.error('Vui lòng chọn hoặc nhập tên ngân hàng nhận tiền hoàn.');
        return;
      }
      if (!refundAccountNumber.trim()) {
        toast.error('Vui lòng nhập số tài khoản nhận tiền hoàn.');
        return;
      }
      if (!refundAccountHolder.trim()) {
        toast.error('Vui lòng nhập họ tên chủ tài khoản nhận tiền hoàn.');
        return;
      }
    }

    try {
      await api.cancelOrder(order.id, {
        reason: finalReason,
        bank_name: isPaidOnline ? refundBankName.trim() : undefined,
        bank_account_number: isPaidOnline ? refundAccountNumber.trim() : undefined,
        bank_account_holder: isPaidOnline ? refundAccountHolder.trim().toUpperCase() : undefined,
      });

      if (isPaidOnline) {
        setOrders((prev) =>
          prev.map((o) =>
            o.id === order.id
              ? {
                  ...o,
                  status: 'refund_pending',
                  statusLabel: 'Chờ Hoàn Tiền',
                  cancelReason: finalReason,
                  bankName: refundBankName.trim(),
                  bankAccountNumber: refundAccountNumber.trim(),
                  bankAccountHolder: refundAccountHolder.trim().toUpperCase(),
                }
              : o
          )
        );
        toast.success(
          `Đã gửi yêu cầu hủy và hoàn tiền cho đơn ${order.order_code}! Cửa hàng sẽ hoàn tiền về tài khoản của bạn.`
        );
      } else {
        setOrders((prev) =>
          prev.map((o) =>
            o.id === order.id
              ? { ...o, status: 'cancelled', statusLabel: 'Đã Hủy Đơn', cancelReason: finalReason }
              : o
          )
        );
        toast.success(`Đã hủy thành công đơn hàng ${order.order_code}. Sản phẩm đã được hoàn lại kho!`);
      }

      setCancellingOrder(null);
      setOrderStatusTab('cancelled');
    } catch (err: unknown) {
      const msg = err instanceof Error ? err.message : 'Lỗi khi hủy đơn hàng.';
      toast.error(msg);
    }
  };

  const handleConfirmReturnOrder = async ({
    order,
    reason,
    bankName,
    accountNumber,
    accountHolder,
  }: ReturnOrderPayload) => {
    try {
      await api.requestReturnOrder(order.id, {
        reason,
        bank_name: bankName,
        bank_account_number: accountNumber,
        bank_account_holder: accountHolder,
      });

      toast.success(
        `Đã gửi yêu cầu trả hàng & hoàn tiền cho đơn ${order.order_code}! Cửa hàng sẽ liên hệ xác nhận và xử lý cho bạn.`
      );
      setReturningOrder(null);
      setRefreshKey((k) => k + 1);
      setOrderStatusTab('cancelled');
    } catch (err: unknown) {
      const msg = err instanceof Error ? err.message : 'Lỗi khi gửi yêu cầu trả hàng.';
      toast.error(msg);
    }
  };

  const handleRatingSuccess = () => {
    setRatingOrder(null);
    setRefreshKey((k) => k + 1);
  };

  return {
    orders,
    loadingOrders,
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
  };
}
