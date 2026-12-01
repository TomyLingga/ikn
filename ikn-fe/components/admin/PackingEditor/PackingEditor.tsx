'use client';

import Icon from '@/components/Icon';
import NumberInput from '@/components/NumberInput';
import { useLang } from '@/components/LanguageProvider';
import type { Order, OrderPallet } from '@/lib/types';

/** Isian rincian palet & batch (A-113): angka sebagai teks agar baris setengah terisi tidak hilang saat mengetik. */
export interface PackingRowForm {
  palletNo: string;
  batchNo: string;
  bags: string;
  netWeightKg: string;
}

export interface PackingForm {
  pallets: PackingRowForm[];
  marks: string;
  containerNo: string;
  sealNo: string;
}

export const emptyPackingRow = (): PackingRowForm => ({ palletNo: '', batchNo: '', bags: '', netWeightKg: '' });

const MAX_ROWS = 200;

export function packingFromOrder(order: Order | null | undefined): PackingForm {
  const details = order?.shipmentDetails;
  const rows = (details?.pallets || []).map((row) => ({
    palletNo: row.palletNo ?? '',
    batchNo: row.batchNo ?? '',
    bags: row.bags == null ? '' : String(row.bags),
    netWeightKg: row.netWeightKg == null ? '' : String(row.netWeightKg),
  }));
  return { pallets: rows, marks: details?.marks ?? '', containerNo: details?.containerNo ?? '', sealNo: details?.sealNo ?? '' };
}

/** Body PUT /admin/orders/{n}/packing (atau tambahan body status shipped); baris tanpa palet dan batch dibuang. */
export function packingPayload(form: PackingForm): { pallets: OrderPallet[]; marks: string | null; containerNo: string | null; sealNo: string | null } {
  const pallets = form.pallets
    .map((row) => ({
      palletNo: row.palletNo.trim() || null,
      batchNo: row.batchNo.trim() || null,
      bags: row.bags.trim() === '' ? null : Number(row.bags),
      netWeightKg: row.netWeightKg.trim() === '' ? null : Number(row.netWeightKg),
    }))
    .filter((row) => row.palletNo || row.batchNo);
  return { pallets, marks: form.marks.trim() || null, containerNo: form.containerNo.trim() || null, sealNo: form.sealNo.trim() || null };
}

export function packingIsEmpty(form: PackingForm): boolean {
  const body = packingPayload(form);
  return body.pallets.length === 0 && !body.marks && !body.containerNo && !body.sealNo;
}

interface PackingEditorProps {
  value: PackingForm;
  onChange: (next: PackingForm) => void;
  /** Tampilkan Marks & Nos, kontainer, dan segel (dokumen ekspor). */
  exportFields?: boolean;
  /** Galat server per kunci (pallets.0.palletNo, marks, ...). */
  errors?: Record<string, string[]>;
}

/**
 * Editor rincian palet & batch (ASUMSI A-113) untuk modal "Tandai dikirim" dan kartu Dokumen invoice di detail order:
 * baris {No. palet, No. batch, jumlah sak, berat bersih kg} + teks ekspor (Marks & Nos, kontainer, segel). Opsional;
 * bila kosong, invoice menampilkan baris barang biasa.
 */
export default function PackingEditor({ value, onChange, exportFields = false, errors = {} }: PackingEditorProps) {
  const { lang } = useLang();
  const t = (id: string, en: string) => (lang === 'en' ? en : id);
  const rowError = (index: number) =>
    ['palletNo', 'batchNo', 'bags', 'netWeightKg'].map((key) => errors[`pallets.${index}.${key}`]?.[0]).find(Boolean) || '';

  const setRow = (index: number, patch: Partial<PackingRowForm>) =>
    onChange({ ...value, pallets: value.pallets.map((row, i) => (i === index ? { ...row, ...patch } : row)) });
  const removeRow = (index: number) => onChange({ ...value, pallets: value.pallets.filter((_, i) => i !== index) });
  const addRow = () => {
    const last = value.pallets[value.pallets.length - 1];
    // Baris baru meneruskan jumlah sak dan berat dari baris sebelumnya (palet seragam, mis. 40 sak = 1.000 kg).
    onChange({ ...value, pallets: [...value.pallets, { ...emptyPackingRow(), bags: last?.bags ?? '', netWeightKg: last?.netWeightKg ?? '' }] });
  };
  const totalBags = value.pallets.reduce((sum, row) => sum + (Number(row.bags) || 0), 0);
  const totalKg = value.pallets.reduce((sum, row) => sum + (Number(row.netWeightKg) || 0), 0);
  const number = (n: number) => n.toLocaleString(lang === 'en' ? 'en-US' : 'id-ID', { maximumFractionDigits: 3 });

  return (
    <div className="pk-editor">
      <div className="pk-table" role="table" aria-label={t('Rincian palet & batch', 'Pallet & batch details')}>
        {value.pallets.length > 0 && (
          <div className="pk-row pk-head" role="row">
            <span role="columnheader">{t('No. palet', 'Pallet No.')}</span>
            <span role="columnheader">{t('No. batch', 'Batch No.')}</span>
            <span role="columnheader">{t('Jumlah sak', 'Bags')}</span>
            <span role="columnheader">{t('Berat bersih (kg)', 'Net weight (kg)')}</span>
            <span aria-hidden="true" />
          </div>
        )}
        {value.pallets.map((row, index) => (
          <div key={index} className="pk-row" role="row">
            <input aria-label={`${t('No. palet', 'Pallet No.')} ${index + 1}`} value={row.palletNo} maxLength={30} onChange={(e) => setRow(index, { palletNo: e.target.value })} placeholder="143" />
            <input aria-label={`${t('No. batch', 'Batch No.')} ${index + 1}`} value={row.batchNo} maxLength={60} onChange={(e) => setRow(index, { batchNo: e.target.value })} placeholder="1060725 - 1150725" />
            <NumberInput aria-label={`${t('Jumlah sak', 'Bags')} ${index + 1}`} min={0} step={1} value={row.bags} onChange={(e) => setRow(index, { bags: e.target.value })} placeholder="40" />
            <NumberInput aria-label={`${t('Berat bersih (kg)', 'Net weight (kg)')} ${index + 1}`} min={0} step="any" decimals={3} value={row.netWeightKg} onChange={(e) => setRow(index, { netWeightKg: e.target.value })} placeholder="1000" />
            <button type="button" className="row-act pk-remove" onClick={() => removeRow(index)} aria-label={`${t('Hapus baris', 'Remove row')} ${index + 1}`}>
              <Icon name="trash" size={14} />
            </button>
            {rowError(index) && <small className="cms-field-error pk-error">{rowError(index)}</small>}
          </div>
        ))}
      </div>
      <div className="pk-foot">
        <button type="button" className="btn btn-line btn-sm" onClick={addRow} disabled={value.pallets.length >= MAX_ROWS}>
          <Icon name="plus" size={14} /> {t('Tambah baris palet', 'Add pallet row')}
        </button>
        {value.pallets.length > 0 && (
          <span className="muted pk-total">
            {value.pallets.length} {t('palet', 'pallets')} · {number(totalBags)} {t('sak', 'bags')} · {number(totalKg)} kg
          </span>
        )}
      </div>
      {exportFields && (
        <>
          <label>
            <span className="field-label">Marks & Nos</span>
            <textarea rows={4} maxLength={500} value={value.marks} onChange={(e) => onChange({ ...value, marks: e.target.value })} placeholder={'247\nCYCLIZED RUBBER\nMADE IN INDONESIA'} />
            {errors.marks?.[0] && <small className="cms-field-error">{errors.marks[0]}</small>}
          </label>
          <div className="admin-form-row">
            <label>
              <span className="field-label">{t('No. kontainer', 'Container No.')}</span>
              <input value={value.containerNo} maxLength={60} onChange={(e) => onChange({ ...value, containerNo: e.target.value })} placeholder="ATLU0010042 / 20'GP" />
              {errors.containerNo?.[0] && <small className="cms-field-error">{errors.containerNo[0]}</small>}
            </label>
            <label>
              <span className="field-label">{t('No. segel', 'Seal No.')}</span>
              <input value={value.sealNo} maxLength={60} onChange={(e) => onChange({ ...value, sealNo: e.target.value })} />
              {errors.sealNo?.[0] && <small className="cms-field-error">{errors.sealNo[0]}</small>}
            </label>
          </div>
        </>
      )}
    </div>
  );
}
