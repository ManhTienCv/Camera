import {
  CheckCircle2,
  Clock,
  CreditCard,
  RotateCcw,
  Truck,
  XCircle,
  type LucideIcon,
} from 'lucide-react';
import type { Order, User } from '../../types';
import type { EnhancedOrder } from './types';

export type OrderStatusTab = EnhancedOrder['status'];

export interface OrderStatusBadgeMeta {
  icon: LucideIcon;
  badgeClass: string;
  iconClass?: string;
}

export const ORDER_STATUS_BADGE_MAP: Record<OrderStatusTab, OrderStatusBadgeMeta> = {
  unpaid: {
    icon: CreditCard,
    badgeClass:
      'inline-flex items-center gap-1.5 text-xs font-bold text-amber-800 bg-amber-50 border border-amber-300 px-3.5 py-1 rounded-full shadow-2xs',
    iconClass: 'text-amber-600',
  },
  pending: {
    icon: Clock,
    badgeClass:
      'inline-flex items-center gap-1.5 text-xs font-bold text-amber-700 bg-amber-50/80 border border-amber-200/80 px-3.5 py-1 rounded-full',
    iconClass: 'text-amber-500',
  },
  shipping: {
    icon: Truck,
    badgeClass:
      'inline-flex items-center gap-1.5 text-xs font-bold text-white bg-blue-600 px-3.5 py-1 rounded-full shadow-2xs',
  },
  delivered: {
    icon: CheckCircle2,
    badgeClass:
      'inline-flex items-center gap-1.5 text-xs font-bold text-white bg-accent-600 px-3.5 py-1 rounded-full shadow-2xs',
  },
  refund_pending: {
    icon: RotateCcw,
    badgeClass:
      'inline-flex items-center gap-1.5 text-xs font-bold text-amber-800 bg-amber-100/90 border border-amber-300 px-3.5 py-1 rounded-full shadow-2xs',
    iconClass: 'text-amber-600',
  },
  cancelled: {
    icon: XCircle,
    badgeClass:
      'inline-flex items-center gap-1.5 text-xs font-bold text-rose-700 bg-rose-50 border border-rose-200 px-3.5 py-1 rounded-full',
    iconClass: 'text-rose-500',
  },
};

export function mapApiOrderToEnhanced(o: Order, user: User): EnhancedOrder {
  let statusType: EnhancedOrder['status'] = 'pending';
  let statusLabel = 'Chờ Duyệt & Đóng Gói';
  const rawStatus = o.order_status || o.status;
  const payStatus = o.payment_status;

  if (rawStatus === 'shipping' || rawStatus === 'delivering') {
    statusType = 'shipping';
    statusLabel = 'Đang Giao (GHN Express)';
  } else if (rawStatus === 'delivered' || rawStatus === 'completed') {
    statusType = 'delivered';
    statusLabel = 'Đã Giao Thành Công';
  } else if (
    rawStatus === 'refund_pending' ||
    payStatus === 'refund_pending' ||
    rawStatus === 'refunded' ||
    payStatus === 'refunded' ||
    (o.cancel_reason && o.cancel_reason.includes('Trả hàng'))
  ) {
    statusType = 'refund_pending';
    statusLabel =
      rawStatus === 'refunded' || payStatus === 'refunded'
        ? 'Đã Hoàn Tiền'
        : 'Chờ Hoàn Tiền (Trả Hàng)';
  } else if (rawStatus === 'cancelled') {
    statusType = 'cancelled';
    statusLabel = 'Đã Hủy Đơn';
  } else if ((payStatus === 'pending' || payStatus === 'unpaid' || !payStatus) && o.payment_method !== 'cod') {
    statusType = 'unpaid';
    statusLabel = 'Chờ Thanh Toán';
  } else {
    statusType = 'pending';
    statusLabel = 'Chờ Duyệt & Đóng Gói';
  }

  return {
    id: String(o.id),
    order_code: o.order_code || `#CAM-${o.id}`,
    date: o.created_at ? new Date(o.created_at).toLocaleDateString('vi-VN') : 'Hôm nay',
    status: statusType,
    statusLabel,
    paymentStatus: payStatus,
    paymentMethodCode: o.payment_method,
    bankName: o.bank_name,
    bankAccountNumber: o.bank_account_number,
    bankAccountHolder: o.bank_account_holder,
    refundRefCode: o.refund_ref_code,
    refundedAt: o.refunded_at,
    isReviewed: Boolean(o.is_reviewed),
    review: o.review || null,
    cancelReason: o.cancel_reason,
    items: (o.items || []).map((i) => ({
      product_id: i.product_id,
      slug: i.slug || i.product_id,
      categoryTag: 'Sản phẩm',
      name: i.name,
      quantity: i.quantity,
      price: i.price,
      image_url: i.image_url,
    })),
    recipientName: o.customer_name || user.fullName || 'Khách hàng',
    recipientPhone: o.customer_phone || user.phone || '0988888888',
    shippingPartner: o.shipping_partner || 'GHN Express',
    shippingAddress: o.shipping_address || 'Địa chỉ nhận hàng',
    trackingCode: o.tracking_code ? `#${o.tracking_code}` : `#GHN-${o.order_code || o.id}`,
    paymentMethod:
      o.payment_method === 'momo'
        ? 'VÍ ĐIỆN TỬ MOMO'
        : o.payment_method === 'vietqr'
        ? 'VIETQR NGÂN HÀNG'
        : 'THU TIỀN KHI NHẬN (COD)',
    totalAmount: o.total_amount,
    journey: [
      {
        time: 'Mới đây',
        title: 'Đặt hàng thành công',
        desc: 'Đơn hàng đã được tiếp nhận trên hệ thống.',
        done: true,
      },
      {
        time: statusType === 'unpaid' ? 'Chưa thanh toán' : statusType === 'pending' ? 'Đang xử lý' : 'Hoàn tất',
        title: statusType === 'unpaid' ? 'Chờ thanh toán qua MoMo/Ngân hàng' : 'Chờ duyệt và đóng gói',
        desc:
          statusType === 'unpaid'
            ? 'Vui lòng hoàn tất thanh toán để kho xử lý đơn.'
            : 'Nhân viên kho đang chuẩn bị sản phẩm.',
        done: statusType !== 'pending' && statusType !== 'unpaid',
        current: statusType === 'pending' || statusType === 'unpaid',
      },
    ],
  };
}

export function computeOrderStatusCounts(orders: EnhancedOrder[]): Record<OrderStatusTab, number> {
  return {
    pending: orders.filter((o) => o.status === 'pending').length,
    unpaid: orders.filter((o) => o.status === 'unpaid').length,
    shipping: orders.filter((o) => o.status === 'shipping').length,
    delivered: orders.filter((o) => o.status === 'delivered').length,
    refund_pending: orders.filter((o) => o.status === 'refund_pending').length,
    cancelled: orders.filter((o) => o.status === 'cancelled').length,
  };
}
