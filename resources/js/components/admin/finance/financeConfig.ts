import {
  CheckCircle2,
  Clock,
  Smartphone,
  XCircle,
  Ban,
  Undo2,
  ArrowRightLeft,
  type LucideIcon,
} from 'lucide-react';
import type { FinanceTransactionItem } from '../../../types';

export interface FinanceStatusConfigItem {
  label: string;
  icon: LucideIcon;
  color: string;
  bg: string;
  border: string;
}

export interface ReconcileStatusInfoItem {
  title: string;
  description: string;
  icon: LucideIcon;
  accentColor: string;
  badgeText: string;
  borderActiveClass: string;
  bgActiveClass: string;
}

export interface ReconcilingItemState {
  order: FinanceTransactionItem;
  availableTargets: string[];
  selectedTarget: string;
}

export const STATUS_CONFIG: Record<string, FinanceStatusConfigItem> = {
  pending: {
    label: 'Chờ thanh toán',
    icon: Clock,
    color: 'text-amber-600 dark:text-amber-400',
    bg: 'bg-amber-50 dark:bg-amber-950/60',
    border: 'border-amber-200 dark:border-amber-800',
  },
  initiated: {
    label: 'Đang chờ MoMo',
    icon: Smartphone,
    color: 'text-pink-600 dark:text-pink-400',
    bg: 'bg-pink-50 dark:bg-pink-950/60',
    border: 'border-pink-200 dark:border-pink-800',
  },
  paid: {
    label: 'Đã thanh toán',
    icon: CheckCircle2,
    color: 'text-emerald-600 dark:text-emerald-400',
    bg: 'bg-emerald-50 dark:bg-emerald-950/60',
    border: 'border-emerald-200 dark:border-emerald-800',
  },
  failed: {
    label: 'Thanh toán thất bại',
    icon: XCircle,
    color: 'text-rose-600 dark:text-rose-400',
    bg: 'bg-rose-50 dark:bg-rose-950/60',
    border: 'border-rose-200 dark:border-rose-800',
  },
  cancelled: {
    label: 'Đã hủy',
    icon: Ban,
    color: 'text-ink-500 dark:text-ink-400',
    bg: 'bg-cream-100 dark:bg-ink-800',
    border: 'border-cream-300 dark:border-ink-700',
  },
  refund_pending: {
    label: 'Chờ hoàn tiền',
    icon: Undo2,
    color: 'text-amber-600 dark:text-amber-400',
    bg: 'bg-amber-50 dark:bg-amber-950/60',
    border: 'border-amber-200 dark:border-amber-800',
  },
  refunded: {
    label: 'Đã hoàn tiền',
    icon: ArrowRightLeft,
    color: 'text-sky-600 dark:text-sky-400',
    bg: 'bg-sky-50 dark:bg-sky-950/60',
    border: 'border-sky-200 dark:border-sky-800',
  },
};

export const RECONCILE_STATUS_INFO: Record<string, ReconcileStatusInfoItem> = {
  paid: {
    title: 'Đã thu tiền COD (Giao thành công)',
    description: 'Shipper đã giao hàng thành công và thu đủ tiền mặt từ khách hàng.',
    icon: CheckCircle2,
    accentColor: 'text-emerald-600 dark:text-emerald-400',
    badgeText: 'Khuyên dùng',
    borderActiveClass: 'border-emerald-500 dark:border-emerald-500 ring-2 ring-emerald-500/20',
    bgActiveClass: 'bg-emerald-50/80 dark:bg-emerald-950/40',
  },
  failed: {
    title: 'Thanh toán thất bại / Hoàn hàng',
    description: 'Khách hàng từ chối nhận, hoàn đơn hoặc giao hàng không thành công.',
    icon: XCircle,
    accentColor: 'text-rose-600 dark:text-rose-400',
    badgeText: 'Thất bại',
    borderActiveClass: 'border-rose-500 dark:border-rose-500 ring-2 ring-rose-500/20',
    bgActiveClass: 'bg-rose-50/80 dark:bg-rose-950/40',
  },
  pending: {
    title: 'Khôi phục Chờ thanh toán',
    description: 'Đơn đang hẹn giao lại hoặc cần đối soát lại với bên chuyển phát.',
    icon: Clock,
    accentColor: 'text-amber-600 dark:text-amber-400',
    badgeText: 'Chờ giao',
    borderActiveClass: 'border-amber-500 dark:border-amber-500 ring-2 ring-amber-500/20',
    bgActiveClass: 'bg-amber-50/80 dark:bg-amber-950/40',
  },
  refund_pending: {
    title: 'Tạo yêu cầu Chờ hoàn tiền',
    description: 'Khách trả hàng sau khi đã thu tiền hoặc có yêu cầu hoàn tiền COD.',
    icon: Undo2,
    accentColor: 'text-amber-600 dark:text-amber-400',
    badgeText: 'Hoàn trả',
    borderActiveClass: 'border-amber-500 dark:border-amber-500 ring-2 ring-amber-500/20',
    bgActiveClass: 'bg-amber-50/80 dark:bg-amber-950/40',
  },
  refunded: {
    title: 'Xác nhận Đã hoàn tiền',
    description: 'Đã hoàn tất chuyển tiền hoàn trả cho khách hàng qua số tài khoản.',
    icon: ArrowRightLeft,
    accentColor: 'text-sky-600 dark:text-sky-400',
    badgeText: 'Đã hoàn',
    borderActiveClass: 'border-sky-500 dark:border-sky-500 ring-2 ring-sky-500/20',
    bgActiveClass: 'bg-sky-50/80 dark:bg-sky-950/40',
  },
};

export const GATEWAY_CONFIG: Record<string, { label: string; badge: string }> = {
  cod: {
    label: 'COD (Tiền mặt)',
    badge: 'bg-amber-100 text-amber-800 dark:bg-amber-950/70 dark:text-amber-300 border-amber-300',
  },
  momo: {
    label: 'Ví MoMo',
    badge: 'bg-pink-100 text-pink-800 dark:bg-pink-950/70 dark:text-pink-300 border-pink-300',
  },
  vietqr: {
    label: 'VietQR 24/7',
    badge: 'bg-emerald-100 text-emerald-800 dark:bg-emerald-950/70 dark:text-emerald-300 border-emerald-300',
  },
  bank_transfer: {
    label: 'VietQR 24/7',
    badge: 'bg-emerald-100 text-emerald-800 dark:bg-emerald-950/70 dark:text-emerald-300 border-emerald-300',
  },
  unknown: {
    label: 'Chưa xác định',
    badge: 'bg-cream-200 text-ink-700 dark:bg-ink-800 dark:text-cream-300 border-cream-300',
  },
};
