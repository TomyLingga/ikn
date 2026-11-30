'use client';

// Alamat untuk permintaan RFQ/sampel (ASUMSI A-100): negara (GET /countries), lalu Indonesia = provinsi + kabupaten/kota
// dari data wilayah (GET /regions), negara lain = teks bebas provinsi/state + kota. Alamat jalan, kode pos, dan pin peta
// (Leaflet lewat AddressMap + pencarian /geo/search; negara lain memakai scope=world).
import { useCallback, useEffect, useMemo, useState } from 'react';
import dynamic from 'next/dynamic';
import Icon from '@/components/Icon';
import Select from '@/components/Select';
import Spinner from '@/components/Spinner';
import { useLang } from '@/components/LanguageProvider';
import { api, errorMessage } from '@/lib/api';
import { countryName, useCountries } from '@/lib/countries';
import type { RequestAddress } from '@/lib/requests';
import type { GeoResult, Region } from '@/lib/types';

const AddressMap = dynamic(() => import('@/components/customer/AddressMap'), {
  ssr: false,
  loading: () => (
    <div className="addr-map addr-map-loading">
      <Spinner label="Memuat peta / Loading map…" />
    </div>
  ),
});

const regionCache = new Map<string, Promise<Region[]>>();

function loadRegions(key: string): Promise<Region[]> {
  if (!regionCache.has(key)) {
    const path = key === 'province' ? '/regions?level=province' : `/regions?parent=${encodeURIComponent(key)}`;
    regionCache.set(
      key,
      api<Region[]>(path).catch((err) => {
        regionCache.delete(key);
        throw err;
      }),
    );
  }
  return regionCache.get(key) as Promise<Region[]>;
}

const WORLD_CENTER: [number, number] = [10, 100];

export interface RequestAddressFieldsProps {
  value: RequestAddress;
  onChange: (next: RequestAddress) => void;
  /** Awalan kunci galat server, mis. "companyAddress" → errors["companyAddress.city"]. */
  prefix: string;
  errors?: Record<string, string>;
  pinRequired?: boolean;
  postalRequired?: boolean;
  /** Teks di bawah judul pin peta. */
  pinHint?: string;
}

export default function RequestAddressFields({ value, onChange, prefix, errors = {}, pinRequired = false, postalRequired = false, pinHint }: RequestAddressFieldsProps) {
  const { lang } = useLang();
  const t = (id: string, en: string) => (lang === 'en' ? en : id);
  const { countries } = useCountries();
  const isIndonesia = value.countryCode === 'ID';

  const set = useCallback(
    (patch: Partial<RequestAddress>) => onChange({ ...value, ...patch }),
    [onChange, value],
  );

  // ---- Wilayah Indonesia ----
  const [provinces, setProvinces] = useState<Region[]>([]);
  const [regencies, setRegencies] = useState<Region[]>([]);
  const [regionError, setRegionError] = useState('');

  useEffect(() => {
    if (!isIndonesia) return;
    loadRegions('province').then(setProvinces).catch((err) => setRegionError(errorMessage(err)));
  }, [isIndonesia]);
  useEffect(() => {
    if (!isIndonesia || !value.provinceCode) {
      setRegencies([]);
      return;
    }
    loadRegions(value.provinceCode).then(setRegencies).catch((err) => setRegionError(errorMessage(err)));
  }, [isIndonesia, value.provinceCode]);

  // ---- Peta ----
  const [geoQuery, setGeoQuery] = useState('');
  const [geoResults, setGeoResults] = useState<GeoResult[]>([]);
  const [geoBusy, setGeoBusy] = useState(false);
  const [geoError, setGeoError] = useState('');
  const [focusKey, setFocusKey] = useState(0);

  async function searchGeo() {
    const q = geoQuery.trim() || [value.addressLine, value.city, value.province].filter(Boolean).join(', ');
    if (!q || geoBusy) return;
    setGeoBusy(true);
    setGeoError('');
    try {
      const scope = isIndonesia ? '' : '&scope=world';
      const results = await api<GeoResult[]>(`/geo/search?q=${encodeURIComponent(q)}${scope}`);
      setGeoResults(results);
      if (results.length === 0) setGeoError(t('Lokasi tidak ditemukan. Coba kata kunci lain atau klik langsung di peta.', 'Location not found. Try another keyword or click on the map.'));
    } catch (err) {
      setGeoError(errorMessage(err, t('Layanan peta tidak tersedia.', 'Map service unavailable.')));
    } finally {
      setGeoBusy(false);
    }
  }

  const setPoint = (lat: number, lng: number, focus = false) => {
    set({ lat: Number(lat.toFixed(6)), lng: Number(lng.toFixed(6)) });
    if (focus) setFocusKey((k) => k + 1);
  };

  const err = (key: string) => errors[`${prefix}.${key}`];
  const fieldError = (key: string) => (err(key) ? <small className="form-error">{err(key)}</small> : null);
  const mapPoint = useMemo(() => ({ lat: value.lat, lng: value.lng }), [value.lat, value.lng]);

  return (
    <>
      <label>
        <span className="label">{t('Negara', 'Country')}</span>
        <Select
          value={value.countryCode}
          required
          onChange={(e) => onChange({ ...value, countryCode: e.target.value, provinceCode: null, regencyCode: null, province: null, city: null })}
        >
          {countries.length === 0 && <option value={value.countryCode}>{countryName(value.countryCode, lang) || value.countryCode}</option>}
          {countries.map((c) => (
            <option key={c.code} value={c.code}>
              {c.name[lang] || c.name.id}
            </option>
          ))}
        </Select>
        {fieldError('countryCode')}
      </label>

      {isIndonesia ? (
        <>
          <label>
            <span className="label">{t('Provinsi', 'Province')}</span>
            <Select
              value={value.provinceCode || ''}
              required
              disabled={provinces.length === 0}
              onChange={(e) => set({ provinceCode: e.target.value || null, regencyCode: null })}
            >
              <option value="">{t('Pilih…', 'Select…')}</option>
              {provinces.map((r) => (
                <option key={r.code} value={r.code}>{r.name}</option>
              ))}
            </Select>
            {fieldError('provinceCode')}
          </label>
          <label>
            <span className="label">{t('Kabupaten / Kota', 'Regency / City')}</span>
            <Select value={value.regencyCode || ''} required disabled={!value.provinceCode} onChange={(e) => set({ regencyCode: e.target.value || null })}>
              <option value="">{value.provinceCode ? t('Pilih…', 'Select…') : '—'}</option>
              {regencies.map((r) => (
                <option key={r.code} value={r.code}>{r.name}</option>
              ))}
            </Select>
            {fieldError('regencyCode')}
          </label>
          {regionError && <p className="form-error co-full" role="alert">{regionError}</p>}
        </>
      ) : (
        <>
          <label>
            <span className="label">{t('Provinsi / negara bagian', 'Province / state')}</span>
            <input value={value.province || ''} onChange={(e) => set({ province: e.target.value })} required maxLength={120} />
            {fieldError('province')}
          </label>
          <label>
            <span className="label">{t('Kota', 'City')}</span>
            <input value={value.city || ''} onChange={(e) => set({ city: e.target.value })} required maxLength={120} />
            {fieldError('city')}
          </label>
        </>
      )}

      <label className="co-full">
        <span className="label">{t('Alamat jalan', 'Street address')}</span>
        <textarea
          value={value.addressLine}
          onChange={(e) => set({ addressLine: e.target.value })}
          rows={2}
          required
          maxLength={1000}
          placeholder={t('Jalan, nomor, kawasan, patokan', 'Street, number, area, landmark')}
        />
        {fieldError('addressLine')}
      </label>
      <label>
        <span className="label">{postalRequired ? t('Kode pos', 'Postal code') : t('Kode pos (opsional)', 'Postal code (optional)')}</span>
        <input value={value.postalCode || ''} onChange={(e) => set({ postalCode: e.target.value })} required={postalRequired} maxLength={12} />
        {fieldError('postalCode')}
      </label>

      <div className="co-full addr-map-block">
        <span className="label">{pinRequired ? t('Titik lokasi di peta', 'Map pin') : t('Titik lokasi di peta (opsional)', 'Map pin (optional)')}</span>
        {pinHint && <small className="addr-map-why">{pinHint}</small>}
        <div className="addr-geo-search">
          <input
            value={geoQuery}
            onChange={(e) => setGeoQuery(e.target.value)}
            placeholder={t('Cari alamat, kawasan, atau nama tempat', 'Search address, area or place name')}
            onKeyDown={(e) => {
              if (e.key === 'Enter') {
                e.preventDefault();
                void searchGeo();
              }
            }}
          />
          <button type="button" className="btn btn-line btn-sm" onClick={() => void searchGeo()} disabled={geoBusy}>
            <Icon name="compass" size={15} /> {geoBusy ? t('Mencari…', 'Searching…') : t('Cari', 'Search')}
          </button>
        </div>
        {geoResults.length > 0 && (
          <ul className="addr-geo-results">
            {geoResults.map((r, i) => (
              <li key={`${r.lat}-${r.lng}-${i}`}>
                <button
                  type="button"
                  onClick={() => {
                    setPoint(r.lat, r.lng, true);
                    setGeoResults([]);
                  }}
                >
                  <Icon name="pin" size={14} /> {r.displayName}
                </button>
              </li>
            ))}
          </ul>
        )}
        <AddressMap
          lat={mapPoint.lat}
          lng={mapPoint.lng}
          onChange={(lat, lng) => setPoint(lat, lng)}
          focusKey={focusKey}
          defaultCenter={isIndonesia ? undefined : WORLD_CENTER}
          defaultZoom={isIndonesia ? undefined : 3}
        />
        <div className="addr-map-foot">
          <span className="qty-moq">
            {value.lat != null && value.lng != null
              ? `${value.lat}, ${value.lng}`
              : t('Klik peta atau cari alamat untuk menandai lokasi. Pin bisa digeser.', 'Click the map or search to place a pin. You can drag the pin.')}
          </span>
          {value.lat != null && (
            <button type="button" className="link" onClick={() => set({ lat: null, lng: null })}>
              {t('Hapus titik', 'Clear pin')}
            </button>
          )}
        </div>
        {geoError && <p className="form-error" role="alert">{geoError}</p>}
        {fieldError('lat') || fieldError('lng')}
      </div>
    </>
  );
}
