import { useState, useEffect, useMemo } from 'react';
import { api } from '../lib/api';
import type { Address, User } from '../types';
import type { SelectedLocationData } from '../components/MapLocationPicker';
import { calculateShippingFee } from '../services/shipping.service';

export type ShippingCalculationResult = ReturnType<typeof calculateShippingFee>;

export interface CheckoutFormState {
  name: string;
  email: string;
  phone: string;
  address: string;
  city: string;
  payment: string;
  carrierId: string;
}

export interface GhnProvinceOption {
  ProvinceID: number;
  ProvinceName: string;
}

export interface GhnDistrictOption {
  DistrictID: number;
  DistrictName: string;
}

export interface GhnWardOption {
  WardCode: string;
  WardName: string;
}

export function useCheckoutShipping(user: User | null, subtotal: number) {
  const [savedAddresses, setSavedAddresses] = useState<Address[]>([]);
  const [selectedAddressId, setSelectedAddressId] = useState<string | null>(null);
  const [settingsTick, setSettingsTick] = useState(0);

  // GHN Optional Address Selector (graceful fallback: ẩn hoàn toàn nếu API GHN lỗi/hết hạn token)
  const [ghnProvinces, setGhnProvinces] = useState<GhnProvinceOption[]>([]);
  const [ghnDistricts, setGhnDistricts] = useState<GhnDistrictOption[]>([]);
  const [ghnWards, setGhnWards] = useState<GhnWardOption[]>([]);
  const [selectedProvinceId, setSelectedProvinceId] = useState<number | ''>('');
  const [selectedDistrictId, setSelectedDistrictId] = useState<number | ''>('');
  const [selectedWardCode, setSelectedWardCode] = useState<string>('');
  const [loadingGhnDistricts, setLoadingGhnDistricts] = useState(false);
  const [loadingGhnWards, setLoadingGhnWards] = useState(false);

  const [form, setForm] = useState<CheckoutFormState>({
    name: user?.fullName || '',
    email: user?.email || '',
    phone: user?.phone || '',
    address: '',
    city: 'Hà Nội',
    payment: 'vietqr',
    carrierId: 'ghn',
  });

  // Lắng nghe cập nhật StoreSetting để đồng bộ Freeship 1.000.000đ / 30.000đ
  useEffect(() => {
    const handleSettingsUpdated = () => setSettingsTick((t) => t + 1);
    window.addEventListener('store_settings_updated', handleSettingsUpdated);
    return () => window.removeEventListener('store_settings_updated', handleSettingsUpdated);
  }, []);

  // Tải danh sách Tỉnh/Thành GHN (fallback êm khi API GHN lỗi)
  useEffect(() => {
    let active = true;
    (async () => {
      try {
        const list = await api.getGhnProvinces();
        if (active && Array.isArray(list) && list.length > 0) {
          setGhnProvinces(list);
        }
      } catch {
        // Fallback êm: giữ luồng nhập địa chỉ / bản đồ bình thường
      }
    })();
    return () => {
      active = false;
    };
  }, []);

  // Đồng bộ thông tin cơ bản khi người dùng đăng nhập
  useEffect(() => {
    if (user) {
      setForm((prev) => ({
        ...prev,
        name: prev.name || user.fullName || '',
        email: prev.email || user.email || '',
        phone: prev.phone || user.phone || '',
      }));
    }
  }, [user]);

  // Tải sổ địa chỉ đã lưu
  useEffect(() => {
    if (!user) return;

    let active = true;
    (async () => {
      try {
        const addrs = await api.getAddresses();
        if (!active) return;
        setSavedAddresses(addrs || []);
        const def = addrs.find((a) => a.isDefault);
        if (def) {
          setSelectedAddressId(def.id);
          setForm((prev) => ({
            ...prev,
            name: def.recipientName || prev.name,
            phone: def.phone || prev.phone,
            address: def.address || prev.address,
            city: def.city || prev.city,
          }));
        }
      } catch (e) {
        console.error('Error fetching addresses:', e);
      }
    })();

    return () => {
      active = false;
    };
  }, [user]);

  const handleMapConfirm = (data: SelectedLocationData) => {
    setSelectedAddressId(null);
    setForm((prev) => ({
      ...prev,
      city: data.city || prev.city,
      address: data.detailAddress
        ? `${data.detailAddress}, ${data.administrativeArea}`
        : data.fullAddress,
    }));
  };

  const handleSelectSavedAddress = (addr: Address) => {
    setSelectedAddressId(addr.id);
    setForm((prev) => ({
      ...prev,
      name: addr.recipientName || prev.name,
      phone: addr.phone || prev.phone,
      address: addr.address || prev.address,
      city: addr.city || prev.city,
    }));
  };

  const handleSelectGhnProvince = async (provinceIdStr: string) => {
    const pid = provinceIdStr ? Number(provinceIdStr) : '';
    setSelectedProvinceId(pid);
    setSelectedDistrictId('');
    setSelectedWardCode('');
    setGhnDistricts([]);
    setGhnWards([]);

    if (!pid) return;
    const matchedProvince = ghnProvinces.find((p) => p.ProvinceID === pid);
    if (matchedProvince) {
      setForm((prev) => ({ ...prev, city: matchedProvince.ProvinceName }));
    }

    setLoadingGhnDistricts(true);
    try {
      const dists = await api.getGhnDistricts(pid);
      if (Array.isArray(dists)) {
        setGhnDistricts(dists);
      }
    } catch {
      setGhnDistricts([]);
    } finally {
      setLoadingGhnDistricts(false);
    }
  };

  const handleSelectGhnDistrict = async (districtIdStr: string) => {
    const did = districtIdStr ? Number(districtIdStr) : '';
    setSelectedDistrictId(did);
    setSelectedWardCode('');
    setGhnWards([]);

    if (!did) return;
    setLoadingGhnWards(true);
    try {
      const wards = await api.getGhnWards(did);
      if (Array.isArray(wards)) {
        setGhnWards(wards);
      }
    } catch {
      setGhnWards([]);
    } finally {
      setLoadingGhnWards(false);
    }
  };

  const shippingCalculation = useMemo(
    () =>
      calculateShippingFee({
        carrierId: form.carrierId,
        subtotal,
        province: form.city,
      }),
    // settingsTick bảo đảm tính lại ngay khi StoreSetting đồng bộ từ API
    [form.carrierId, form.city, subtotal, settingsTick]
  );

  return {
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
  };
}
