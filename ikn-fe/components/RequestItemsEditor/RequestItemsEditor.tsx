'use client';

// Baris produk permintaan RFQ/sampel: produk (Select berpencarian dari katalog terbit), jumlah (NumberInput, RFQ saja;
// jumlah sampel ditentukan tim IKN, ASUMSI A-112), catatan opsional. Minimal satu baris; batas baris dari GET /requests/config.
import Icon from '@/components/Icon';
import NumberInput from '@/components/NumberInput';
import Select from '@/components/Select';
import { useLang } from '@/components/LanguageProvider';
import { tr } from '@/lib/cms';
import type { RequestItemInput } from '@/lib/requests';
import type { Product } from '@/lib/types';

export interface RequestItemsEditorProps {
  items: RequestItemInput[];
  onChange: (items: RequestItemInput[]) => void;
  products: Product[];
  maxItems: number;
  errors?: Record<string, string>;
  /** Label kolom catatan (RFQ: spesifikasi, sampel: keperluan). */
  noteLabel?: string;
  /** false = tanpa kolom jumlah (permintaan sampel). */
  withQuantity?: boolean;
}

export const emptyItem = (productId: number | null = null): RequestItemInput => ({ productId, quantity: 1, specNote: '' });

export default function RequestItemsEditor({ items, onChange, products, maxItems, errors = {}, noteLabel, withQuantity = true }: RequestItemsEditorProps) {
  const { lang } = useLang();
  const t = (id: string, en: string) => (lang === 'en' ? en : id);
  const update = (index: number, patch: Partial<RequestItemInput>) =>
    onChange(items.map((item, i) => (i === index ? { ...item, ...patch } : item)));

  return (
    <div className="req-items">
      {items.map((item, index) => {
        const product = products.find((p) => p.id === item.productId);
        return (
          <div className="req-item co-fields" key={index}>
            <label className="co-full">
              <span className="label">{t('Produk', 'Product')} {items.length > 1 ? index + 1 : ''}</span>
              <Select value={item.productId ? String(item.productId) : ''} required onChange={(e) => update(index, { productId: e.target.value ? Number(e.target.value) : null })}>
                <option value="">{t('Pilih produk…', 'Select a product…')}</option>
                {products.map((p) => (
                  <option key={p.id} value={p.id} data-keywords={`${p.code} ${p.slug}`}>
                    {tr(p.name, lang)}
                  </option>
                ))}
              </Select>
              {errors[`items.${index}.productId`] && <small className="form-error">{errors[`items.${index}.productId`]}</small>}
            </label>
            {withQuantity && (
              <label>
                <span className="label">
                  {t('Jumlah', 'Quantity')}
                  {product?.unit ? ` (${product.unit})` : ''}
                </span>
                <NumberInput min={0.01} step={0.01} value={item.quantity} required onChange={(e) => update(index, { quantity: Number(e.target.value) || 0 })} />
                {errors[`items.${index}.quantity`] && <small className="form-error">{errors[`items.${index}.quantity`]}</small>}
              </label>
            )}
            <label className={withQuantity ? undefined : 'co-full'}>
              <span className="label">{noteLabel || t('Catatan spesifikasi (opsional)', 'Specification note (optional)')}</span>
              <input value={item.specNote} onChange={(e) => update(index, { specNote: e.target.value })} maxLength={1000} />
            </label>
            {items.length > 1 && (
              <div className="co-full req-item-actions">
                <button type="button" className="link" onClick={() => onChange(items.filter((_, i) => i !== index))}>
                  <Icon name="trash" size={14} /> {t('Hapus baris', 'Remove line')}
                </button>
              </div>
            )}
          </div>
        );
      })}
      {items.length < maxItems && (
        <button type="button" className="btn btn-line btn-sm" onClick={() => onChange([...items, emptyItem()])}>
          <Icon name="plus" size={15} /> {t('Tambah produk', 'Add product')}
        </button>
      )}
      {errors.items && <small className="form-error">{errors.items}</small>}
    </div>
  );
}
