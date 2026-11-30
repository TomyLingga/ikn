'use client';

// Blok data pemohon bersama formulir RFQ dan sampel (ASUMSI A-100): perusahaan, jenis usaha (Lainnya = isian bebas),
// alamat perusahaan, PIC (nama, HP/WhatsApp lewat PhoneInput, email). Validasi tampilan lewat lib/validation.
import PhoneInput from '@/components/PhoneInput';
import Select from '@/components/Select';
import RequestAddressFields from '@/components/RequestAddressFields';
import { useLang } from '@/components/LanguageProvider';
import type { BusinessType, RequesterInput } from '@/lib/requests';
import { emailError, phoneError } from '@/lib/validation';

export interface RequesterFieldsProps {
  value: RequesterInput;
  onChange: (next: RequesterInput) => void;
  businessTypes: BusinessType[];
  errors?: Record<string, string>;
}

export default function RequesterFields({ value, onChange, businessTypes, errors = {} }: RequesterFieldsProps) {
  const { lang } = useLang();
  const t = (id: string, en: string) => (lang === 'en' ? en : id);
  const set = <K extends keyof RequesterInput>(key: K, next: RequesterInput[K]) => onChange({ ...value, [key]: next });
  const fieldError = (key: string, local = '') =>
    local ? <small className="form-error" role="alert">{local}</small> : errors[key] ? <small className="form-error">{errors[key]}</small> : null;

  return (
    <>
      <fieldset className="req-fieldset">
        <legend className="req-legend">{t('Data perusahaan', 'Company details')}</legend>
        <div className="co-fields">
          <label className="co-full">
            <span className="label">{t('Nama perusahaan', 'Company name')}</span>
            <input value={value.companyName} onChange={(e) => set('companyName', e.target.value)} required maxLength={160} autoComplete="organization" />
            {fieldError('companyName')}
          </label>
          <label>
            <span className="label">{t('Jenis usaha', 'Type of business')}</span>
            <Select value={value.businessType} required onChange={(e) => set('businessType', e.target.value)}>
              <option value="">{t('Pilih…', 'Select…')}</option>
              {businessTypes.map((type) => (
                <option key={type.code} value={type.code}>
                  {type.label[lang] || type.label.id}
                </option>
              ))}
            </Select>
            {fieldError('businessType')}
          </label>
          {value.businessType === 'other' ? (
            <label>
              <span className="label">{t('Sebutkan jenis usaha', 'Specify type of business')}</span>
              <input value={value.businessTypeOther} onChange={(e) => set('businessTypeOther', e.target.value)} required maxLength={120} />
              {fieldError('businessTypeOther')}
            </label>
          ) : (
            <span aria-hidden="true" />
          )}
          <RequestAddressFields
            value={value.companyAddress}
            onChange={(next) => set('companyAddress', next)}
            prefix="companyAddress"
            errors={errors}
          />
        </div>
      </fieldset>

      <fieldset className="req-fieldset">
        <legend className="req-legend">{t('Kontak PIC', 'Person in charge (PIC)')}</legend>
        <div className="co-fields">
          <label className="co-full">
            <span className="label">{t('Nama PIC', 'PIC name')}</span>
            <input value={value.picName} onChange={(e) => set('picName', e.target.value)} required maxLength={120} autoComplete="name" />
            {fieldError('picName')}
          </label>
          <label>
            <span className="label">{t('HP / WhatsApp PIC', 'PIC mobile / WhatsApp')}</span>
            <PhoneInput value={value.picPhone} onChange={(phone) => set('picPhone', phone)} required invalid={!!phoneError(value.picPhone, lang)} />
            {fieldError('picPhone', phoneError(value.picPhone, lang))}
          </label>
          <label>
            <span className="label">{t('Email PIC', 'PIC email')}</span>
            <input
              type="email"
              value={value.picEmail}
              onChange={(e) => set('picEmail', e.target.value)}
              required
              maxLength={190}
              autoComplete="email"
              aria-invalid={!!emailError(value.picEmail, lang)}
            />
            {fieldError('picEmail', emailError(value.picEmail, lang))}
            <small className="req-hint">{t('Nomor permintaan dan tautan pelacakan dikirim ke email ini.', 'The request number and tracking link are sent to this email.')}</small>
          </label>
        </div>
      </fieldset>
    </>
  );
}
