/**
 * VietQR Configuration & Service for CameraHub Store
 */
import { getStoreSettings } from '../lib/settings';

export interface VietQRConfig {
  bankId: string;
  bankName: string;
  bankFullName: string;
  accountNo: string;
  accountName: string;
}

export const VIETQR_CONFIG: VietQRConfig = {
  bankId: 'VCB', // Vietcombank BIN: 970436
  bankName: 'Vietcombank',
  bankFullName: 'Ngân hàng TMCP Ngoại Thương Việt Nam (VCB)',
  accountNo: '88888888',
  accountName: 'NGUYEN MANH TIEN',
};

const BANK_SHORT_CODE_MAP: Record<string, string> = {
  vietcombank: 'VCB',
  vcb: 'VCB',
  '970436': 'VCB',
  mbbank: 'MB',
  mb: 'MB',
  '970422': 'MB',
  techcombank: 'TCB',
  tcb: 'TCB',
  '970407': 'TCB',
  bidv: 'BIDV',
  '970418': 'BIDV',
  vietinbank: 'ICB',
  icb: 'ICB',
  '970415': 'ICB',
  tpbank: 'TPB',
  tpb: 'TPB',
  '970423': 'TPB',
  vpbank: 'VPB',
  vpb: 'VPB',
  '970432': 'VPB',
  acb: 'ACB',
  '970416': 'ACB',
  agribank: 'VBA',
  vba: 'VBA',
  '970405': 'VBA',
  sacombank: 'STB',
  stb: 'STB',
  '970403': 'STB',
};

export function normalizeVietQrBankId(bankId: string): string {
  const key = (bankId || '').trim().toLowerCase();
  return BANK_SHORT_CODE_MAP[key] || (bankId || 'VCB').trim().toUpperCase();
}

export const vietqrService = {
  getConfig(): VietQRConfig {
    const settings = getStoreSettings();
    return {
      bankId: normalizeVietQrBankId(settings.bankId || VIETQR_CONFIG.bankId),
      bankName: settings.bankName || VIETQR_CONFIG.bankName,
      bankFullName: settings.bankFullName || VIETQR_CONFIG.bankFullName,
      accountNo: settings.bankAccountNumber || VIETQR_CONFIG.accountNo,
      accountName: settings.bankAccountName || VIETQR_CONFIG.accountName,
    };
  },

  /**
   * Generates dynamic VietQR image URL with canonical shortName/BIN
   */
  generateQRUrl(params: {
    amount: number;
    orderCode: string;
    template?: 'compact2' | 'compact' | 'qr_only';
    bankId?: string;
    accountNo?: string;
    accountName?: string;
  }): string {
    const config = this.getConfig();
    const {
      amount,
      orderCode,
      template = 'compact2',
      bankId = config.bankId,
      accountNo = config.accountNo,
      accountName = config.accountName,
    } = params;
    const normalizedBank = normalizeVietQrBankId(bankId);
    const safeAccountNo = encodeURIComponent((accountNo || '').replace(/\s+/g, ''));
    const safeAmount = Math.max(0, Math.round(amount));
    const safeCode = encodeURIComponent(orderCode.trim());
    const safeAccountName = encodeURIComponent((accountName || '').trim());

    return `https://img.vietqr.io/image/${normalizedBank}-${safeAccountNo}-${template}.png?amount=${safeAmount}&addInfo=${safeCode}&accountName=${safeAccountName}`;
  },

  /**
   * Copy helper with modern Clipboard API and fallback
   */
  async copyText(text: string): Promise<boolean> {
    try {
      if (navigator.clipboard && window.isSecureContext) {
        await navigator.clipboard.writeText(text);
        return true;
      }
      const textArea = document.createElement('textarea');
      textArea.value = text;
      textArea.style.position = 'fixed';
      textArea.style.left = '-999999px';
      document.body.appendChild(textArea);
      textArea.focus();
      textArea.select();
      const successful = document.execCommand('copy');
      document.body.removeChild(textArea);
      return successful;
    } catch (err) {
      console.error('Failed to copy text:', err);
      return false;
    }
  },
};
