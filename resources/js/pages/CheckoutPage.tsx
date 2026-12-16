import React, { useState, useEffect } from 'react';
import { ArrowLeft, ChevronRight, Clock, Flame, ShieldCheck, Sparkles } from 'lucide-react';
import type { Page } from '../types';
import { useCart } from '../context/CartContext';
import { useAuth } from '../context/AuthContext';
import { api } from '../lib/api';
import { formatCurrency } from '../lib/utils';
import { MapLocationPicker } from '../components/MapLocationPicker';
import { useToast } from '../context/ToastContext';
import { useCheckoutShipping } from '../hooks/useCheckoutShipping';
import {
  PaymentMethodSelector,
  CheckoutShippingForm,
  CheckoutOrderSummary,
  CheckoutVoucherModal,
  CheckoutLeaveModal,
  CheckoutExpiredModal,
  type AppliedVoucher,
  type VoucherItem,
} from '../components/checkout';

interface Props {
  onNavigate: (page: Page) => void;
}

const CHECKOUT_DURATION_SECONDS = 15 * 60; // 15 minutes session

export function CheckoutPage({ onNavigate }: Props) {
  const { items, subtotal, clearCart } = useCart();
  const { user, openAuthModal } = useAuth();
  const toast = useToast();

  const [submitting, setSubmitting] = useState(false);
  const [isMapOpen, setIsMapOpen] = useState(false);
  const [isLeaveModalOpen, setIsLeaveModalOpen] = useState(false);
  const [isVoucherModalOpen, setIsVoucherModalOpen] = useState(false);

  const {
    form,
    setForm,
    savedAddresses,
    selectedAddressId,
    ghnProvinces,
    ghnDistricts,
    ghnWards,
    selectedProvinceId,
    selectedDistrictId,
    selectedWardCode,
    setSelectedWardCode,
    loadingGhnDistricts,
    loadingGhnWards,
    shippingCalculation,
    handleMapConfirm,
    handleSelectSavedAddress,
    handleSelectGhnProvince,
    handleSelectGhnDistrict,
  } = useCheckoutShipping(user, subtotal);

  // Voucher State
  const [availableVouchers, setAvailableVouchers] = useState<VoucherItem[]>([]);
  const [voucherCodeInput, setVoucherCodeInput] = useState('');
  const [appliedVoucher, setAppliedVoucher] = useState<AppliedVoucher | null>(null);
  const [voucherLoading, setVoucherLoading] = useState(false);

  useEffect(() => {
    let active = true;
    (async () => {
      try {
        const vList = await api.getAvailableVouchers();
        if (active) setAvailableVouchers(vList || []);
      } catch (e) {
        console.warn('Could not load vouchers:', e);
      }
    })();
    return () => {
      active = false;
    };
  }, []);

  // 15-minute Session Countdown Timer
  const [timeLeft, setTimeLeft] = useState<number>(CHECKOUT_DURATION_SECONDS);
  const [isExpired, setIsExpired] = useState<boolean>(false);

  useEffect(() => {
    const storedDeadline = sessionStorage.getItem('camerahub_checkout_deadline');
    let targetDeadline = storedDeadline ? parseInt(storedDeadline, 10) : 0;

    if (!targetDeadline || targetDeadline <= Date.now()) {
      targetDeadline = Date.now() + CHECKOUT_DURATION_SECONDS * 1000;
      sessionStorage.setItem('camerahub_checkout_deadline', String(targetDeadline));
    }

    const updateTimer = () => {
      const remaining = Math.max(0, Math.floor((targetDeadline - Date.now()) / 1000));
      setTimeLeft(remaining);
      if (remaining <= 0) {
        setIsExpired(true);
      }
    };

    updateTimer();
    const timer = setInterval(updateTimer, 1000);
    return () => clearInterval(timer);
  }, []);

  const minutes = Math.floor(timeLeft / 60);
  const seconds = timeLeft % 60;
  const formattedTime = `${String(minutes).padStart(2, '0')}:${String(seconds).padStart(2, '0')}`;
  const progressPercent = (timeLeft / CHECKOUT_DURATION_SECONDS) * 100;

  const handleApplyVoucher = async (codeToApply?: string) => {
    const code = (codeToApply || voucherCodeInput).trim().toUpperCase();
    if (!code) {
      toast.warning('Vui lòng nhập mã giảm giá');
      return;
    }

    try {
      setVoucherLoading(true);
      const res = await api.applyVoucher(code, subtotal);
      if (res.valid && res.voucher) {
        setAppliedVoucher(res.voucher);
        setVoucherCodeInput(res.voucher.code);
        toast.success(`Đã áp dụng mã "${res.voucher.code}": -${formatCurrency(res.voucher.discount_amount)}`);
      } else {
        toast.error(res.message || 'Mã giảm giá không hợp lệ hoặc đã hết hạn');
      }
    } catch (err: unknown) {
      const msg = err instanceof Error ? err.message : 'Không thể áp dụng mã giảm giá';
      toast.error(msg);
    } finally {
      setVoucherLoading(false);
    }
  };

  const handleRemoveVoucher = () => {
    setAppliedVoucher(null);
    setVoucherCodeInput('');
    toast.info('Đã hủy áp dụng mã giảm giá');
  };

  const shippingFee = shippingCalculation.fee;
  const voucherDiscount = appliedVoucher ? appliedVoucher.discount_amount : 0;
  const total = Math.max(0, subtotal - voucherDiscount) + shippingFee;

  const handleSubmit = async (e: React.FormEvent) => {
    e.preventDefault();
    if (items.length === 0) return;
    setSubmitting(true);

    try {
      const orderItems = items.map((i) => ({
        product_id: i.product_id,
        name: i.product?.name || 'Sản phẩm Camera',
        price: i.product?.price || 0,
        quantity: i.quantity,
        image_url: i.product?.image_url || '',
      }));

      const order = await api.createOrder({
        customer_name: form.name,
        customer_email: form.email,
        customer_phone: form.phone,
        shipping_address: form.address,
        city: form.city,
        payment_method: form.payment,
        voucher_code: appliedVoucher ? appliedVoucher.code : undefined,
        to_district_id: selectedDistrictId ? Number(selectedDistrictId) : undefined,
        to_ward_code: selectedWardCode || undefined,
        items: orderItems,
      });

      await clearCart();
      sessionStorage.removeItem('camerahub_checkout_deadline');

      if (form.payment === 'momo') {
        toast.success('Đơn hàng đã được tạo thành công! Đang chuyển sang Cổng thanh toán MoMo...');
        onNavigate({ name: 'momo-gateway', orderId: order.id });
        return;
      }

      onNavigate({ name: 'order-success', orderId: order.id });
    } catch (err: unknown) {
      console.error('Failed to create order:', err);
      const msg = err instanceof Error ? err.message : 'Không thể tạo đơn hàng. Vui lòng kiểm tra lại thông tin.';
      toast.error(msg);
    } finally {
      setSubmitting(false);
    }
  };

  if (!user) {
    return (
      <div className="w-full max-w-2xl mx-auto px-4 py-20 text-center animate-fade-in">
        <div className="w-20 h-20 bg-cream-100 dark:bg-ink-800 rounded-3xl flex items-center justify-center mx-auto mb-6 text-accent-600 border border-cream-200 dark:border-ink-700 shadow-xs">
          <ShieldCheck size={36} />
        </div>
        <h1 className="font-display font-bold text-2xl text-ink-900 dark:text-cream-100 mb-2">
          Yêu cầu đăng nhập tài khoản
        </h1>
        <p className="text-ink-500 dark:text-cream-400 mb-8 max-w-md mx-auto text-sm leading-relaxed">
          Vui lòng đăng nhập tài khoản để xác thực danh tính, sử dụng địa chỉ giao hàng và hoàn tất đặt hàng an toàn.
        </p>
        <div className="flex flex-wrap items-center justify-center gap-4">
          <button
            type="button"
            onClick={() => {
              sessionStorage.removeItem('camerahub_checkout_deadline');
              onNavigate({ name: 'cart' });
            }}
            className="btn-secondary px-6 py-3 text-sm font-bold cursor-pointer"
          >
            Quay lại giỏ hàng
          </button>
          <button
            type="button"
            onClick={() => openAuthModal('login')}
            className="btn-accent px-8 py-3 text-sm font-bold shadow-md hover:shadow-lg cursor-pointer"
          >
            Đăng nhập ngay
          </button>
        </div>
      </div>
    );
  }

  if (items.length === 0) {
    return (
      <div className="w-full max-w-2xl mx-auto px-4 py-16 text-center animate-fade-in">
        <h1 className="font-display font-bold text-2xl text-ink-900 dark:text-cream-100 mb-3">
          Không có sản phẩm để thanh toán
        </h1>
        <p className="text-ink-400 dark:text-cream-400 mb-8">Giỏ hàng của bạn đang trống.</p>
        <button onClick={() => onNavigate({ name: 'catalog' })} className="btn-primary">
          Khám phá sản phẩm
        </button>
      </div>
    );
  }

  return (
    <div className="w-full max-w-7xl mx-auto px-4 sm:px-6 lg:px-8 py-8">
      {/* Breadcrumb & Back to Cart */}
      <div className="flex flex-wrap items-center justify-between gap-2 sm:gap-4 mb-4">
        <div className="flex items-center gap-2 text-sm text-ink-400 dark:text-cream-400">
          <button
            onClick={() => {
              sessionStorage.removeItem('camerahub_checkout_deadline');
              onNavigate({ name: 'home' });
            }}
            className="hover:text-ink-700 dark:hover:text-cream-200 cursor-pointer"
          >
            Trang chủ
          </button>
          <ChevronRight size={14} />
          <button
            onClick={() => setIsLeaveModalOpen(true)}
            className="hover:text-ink-700 dark:hover:text-cream-200 cursor-pointer"
          >
            Giỏ hàng
          </button>
          <ChevronRight size={14} />
          <span className="text-ink-700 dark:text-cream-200 font-semibold">Thanh toán</span>
        </div>

        <button
          type="button"
          onClick={() => setIsLeaveModalOpen(true)}
          className="inline-flex items-center gap-1.5 px-3.5 py-1.5 bg-cream-100 dark:bg-ink-800 hover:bg-cream-200 dark:hover:bg-ink-700 text-ink-700 dark:text-cream-200 rounded-full text-xs font-bold transition-all cursor-pointer shadow-2xs active:scale-95 border border-cream-200 dark:border-ink-700"
        >
          <ArrowLeft size={13} />
          <span>Quay về Giỏ hàng</span>
        </button>
      </div>

      {/* Heading & 15-min Countdown Badge */}
      <div className="flex flex-wrap items-center justify-between gap-4 mb-6">
        <div>
          <h1 className="font-display font-bold text-2xl sm:text-3xl text-ink-900 dark:text-cream-100">
            Thanh toán đơn hàng
          </h1>
          <p className="text-xs text-ink-500 dark:text-cream-400 mt-1">
            Hoàn tất thông tin giao hàng và chọn hình thức thanh toán an toàn
          </p>
        </div>

        <div className="flex items-center gap-3 bg-white dark:bg-ink-900 px-4 py-2.5 rounded-2xl border border-cream-200 dark:border-ink-800 shadow-xs">
          <div className="w-8 h-8 rounded-xl bg-amber-50 dark:bg-amber-950/60 text-amber-600 dark:text-amber-400 flex items-center justify-center border border-amber-200 dark:border-amber-800">
            <Flame size={18} className="text-amber-500 animate-pulse" />
          </div>
          <div>
            <div className="text-[11px] font-bold text-ink-500 dark:text-ink-400 uppercase tracking-wider">
              Thời gian giữ hàng
            </div>
            <div className="font-display font-bold text-base text-accent-600 dark:text-accent-400 flex items-center gap-1.5">
              <Clock size={14} className="text-accent-500" />
              <span>{formattedTime}</span>
            </div>
          </div>
        </div>
      </div>

      {/* Urgency Progress Bar */}
      <div className="mb-8 bg-amber-50/80 dark:bg-amber-950/40 border border-amber-200/80 dark:border-amber-800/60 rounded-2xl p-3.5 space-y-2">
        <div className="flex items-center justify-between text-xs text-amber-900 dark:text-amber-200">
          <span className="font-semibold flex items-center gap-1.5">
            <Sparkles size={14} className="text-amber-600 dark:text-amber-400" />
            Giỏ hàng của bạn đang được giữ chỗ trong 15 phút
          </span>
          <span className="font-bold font-mono">{formattedTime}</span>
        </div>
        <div className="w-full bg-amber-200/70 dark:bg-amber-900/60 h-1.5 rounded-full overflow-hidden">
          <div
            className="bg-amber-500 h-full transition-all duration-1000 ease-linear rounded-full"
            style={{ width: `${progressPercent}%` }}
          />
        </div>
      </div>

      <form onSubmit={handleSubmit} className="grid grid-cols-1 lg:grid-cols-3 gap-6 lg:gap-8">
        {/* Left Column: Shipping Form & Payment Method */}
        <div className="lg:col-span-2 space-y-6 min-w-0">
          <CheckoutShippingForm
            form={form}
            onChangeForm={setForm}
            savedAddresses={savedAddresses}
            selectedAddressId={selectedAddressId}
            onSelectSavedAddress={handleSelectSavedAddress}
            onOpenMap={() => setIsMapOpen(true)}
            ghnProvinces={ghnProvinces}
            ghnDistricts={ghnDistricts}
            ghnWards={ghnWards}
            selectedProvinceId={selectedProvinceId}
            selectedDistrictId={selectedDistrictId}
            selectedWardCode={selectedWardCode}
            loadingGhnDistricts={loadingGhnDistricts}
            loadingGhnWards={loadingGhnWards}
            onSelectGhnProvince={(val) => void handleSelectGhnProvince(val)}
            onSelectGhnDistrict={(val) => void handleSelectGhnDistrict(val)}
            onSelectGhnWard={setSelectedWardCode}
            subtotal={subtotal}
            shippingCalculation={shippingCalculation}
          />

          <PaymentMethodSelector
            selectedMethod={form.payment}
            onSelectMethod={(methodId) => setForm((prev) => ({ ...prev, payment: methodId }))}
          />
        </div>

        {/* Right Column: Order Summary */}
        <CheckoutOrderSummary
          items={items}
          subtotal={subtotal}
          shippingCalculation={shippingCalculation}
          total={total}
          submitting={submitting}
          availableVouchers={availableVouchers}
          voucherCodeInput={voucherCodeInput}
          appliedVoucher={appliedVoucher}
          voucherLoading={voucherLoading}
          onChangeVoucherCode={setVoucherCodeInput}
          onApplyVoucher={() => void handleApplyVoucher()}
          onRemoveVoucher={handleRemoveVoucher}
          onOpenVoucherModal={() => setIsVoucherModalOpen(true)}
        />
      </form>

      {/* Modals */}
      <MapLocationPicker
        isOpen={isMapOpen}
        onClose={() => setIsMapOpen(false)}
        onConfirm={handleMapConfirm}
      />

      <CheckoutLeaveModal
        isOpen={isLeaveModalOpen}
        onClose={() => setIsLeaveModalOpen(false)}
        onConfirmLeave={() => {
          setIsLeaveModalOpen(false);
          sessionStorage.removeItem('camerahub_checkout_deadline');
          onNavigate({ name: 'cart' });
        }}
      />

      <CheckoutVoucherModal
        isOpen={isVoucherModalOpen}
        onClose={() => setIsVoucherModalOpen(false)}
        availableVouchers={availableVouchers}
        appliedVoucher={appliedVoucher}
        subtotal={subtotal}
        onApplyVoucher={handleApplyVoucher}
      />

      <CheckoutExpiredModal
        isExpired={isExpired}
        onReturnToCart={() => {
          sessionStorage.removeItem('camerahub_checkout_deadline');
          onNavigate({ name: 'cart' });
        }}
      />
    </div>
  );
}
