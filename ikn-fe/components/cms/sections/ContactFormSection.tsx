'use client';

import { useEffect, useState } from 'react';
import type { FormEvent } from 'react';
import Icon from '@/components/Icon';
import SmartLink from '../SmartLink';
import Select from '@/components/Select';
import { toastError, toastOk, toastWarn } from '@/components/Toast';
import { useLang } from '@/components/LanguageProvider';
import { api, ApiError } from '@/lib/api';
import { CONTACT_QUOTE_CATEGORY_SLUG, tr } from '@/lib/cms';
import type { PageSection, PublicContactCategory } from '@/lib/cms';
import type { FormContent } from '../utils';
import { emailError, isEmail } from '@/lib/validation';
import styles from './ContactFormSection.module.css';

const ui = {
  id: {
    name: 'Nama',
    namePh: 'Nama lengkap',
    email: 'Email',
    category: 'Kategori',
    categoryPh: 'Pilih kategori pesan',
    categoryRequired: 'Pilih kategori pesan dulu.',
    categoriesFailed: 'Daftar kategori tidak dapat dimuat. Muat ulang halaman ini.',
    learnMore: 'Selengkapnya',
    subject: 'Subjek',
    subjectPh: 'Perihal pesan',
    message: 'Pesan',
    messagePh: 'Tulis pesan Anda di sini',
    send: 'Kirim pesan',
    sending: 'Mengirim…',
    sentToast: 'Pesan terkirim',
    failedToast: 'Pesan gagal dikirim',
    checkForm: 'Periksa lagi isian formulir',
    successTitle: 'Terima kasih.',
    successBody: 'Pesan Anda sudah kami terima dan akan ditindaklanjuti tim kami.',
  },
  en: {
    name: 'Name',
    namePh: 'Full name',
    email: 'Email',
    category: 'Category',
    categoryPh: 'Choose a message category',
    categoryRequired: 'Choose a message category first.',
    categoriesFailed: 'The category list could not be loaded. Reload this page.',
    learnMore: 'Learn more',
    subject: 'Subject',
    subjectPh: 'What is this about?',
    message: 'Message',
    messagePh: 'Write your message here',
    send: 'Send message',
    sending: 'Sending…',
    sentToast: 'Message sent',
    failedToast: 'Could not send the message',
    checkForm: 'Check the form again',
    successTitle: 'Thank you.',
    successBody: 'We have received your message and our team will follow up.',
  },
};

interface ContactFormSectionProps {
  section: PageSection;
  /** Kategori aktif dari RSC (fetchSectionExtra). Tidak diisi (halaman tanpa data section) = diambil di klien. */
  categories?: PublicContactCategory[];
}

// Contact form (right column of /kontak): POST /contact. Rendered inside ContactGrid.
// Kategori wajib (ASUMSI A-114): dropdown dari GET /content/contact-categories, teks bantuan + tautan di bawahnya.
export default function ContactFormSection({ section, categories: initialCategories }: ContactFormSectionProps) {
  const { lang } = useLang();
  const c = section.content as FormContent;
  const s = ui[lang] || ui.id;
  const langKey = lang === 'en' ? 'en' : 'id';

  const [categories, setCategories] = useState<PublicContactCategory[]>(initialCategories ?? []);
  const [categoriesError, setCategoriesError] = useState(false);
  const [categoryId, setCategoryId] = useState('');
  const [name, setName] = useState('');
  const [email, setEmail] = useState('');
  const [subject, setSubject] = useState('');
  const [message, setMessage] = useState('');
  const [productSlug, setProductSlug] = useState('');
  const [sending, setSending] = useState(false);
  const [sent, setSent] = useState(false);
  const [fieldErrors, setFieldErrors] = useState<Record<string, string[]>>({});

  // Halaman yang tidak membawa kategori dari server (data section tidak diambil): ambil sekali di klien.
  useEffect(() => {
    // Daftar kosong dari server = API gagal saat render server (safe() memberi []): ambil ulang di klien.
    if (initialCategories !== undefined && initialCategories.length > 0) {
      setCategories(initialCategories);
      return;
    }
    let cancelled = false;
    api<PublicContactCategory[]>('/content/contact-categories')
      .then((rows) => {
        if (!cancelled) setCategories(rows);
      })
      .catch(() => {
        if (!cancelled) setCategoriesError(true);
      });
    return () => {
      cancelled = true;
    };
  }, [initialCategories]);

  // Prefill dari katalog: /kontak?type=quote|stock&product=<slug> (tombol "Minta penawaran").
  useEffect(() => {
    const params = new URLSearchParams(window.location.search);
    const type = params.get('type');
    const product = params.get('product');
    if (!type || !product) return;
    const isQuote = type === 'quote';
    setProductSlug(product);
    setSubject((current) => current || (isQuote
      ? (lang === 'en' ? `Quotation request: ${product}` : `Permintaan penawaran: ${product}`)
      : (lang === 'en' ? `Availability inquiry: ${product}` : `Pertanyaan ketersediaan: ${product}`)));
    setMessage((current) => current || (isQuote
      ? (lang === 'en'
        ? `Hello, I would like to request a quotation for product "${product}". Quantity needed: ___. Please share pricing, lead time and delivery terms.`
        : `Halo, saya ingin meminta penawaran untuk produk "${product}". Jumlah kebutuhan: ___. Mohon informasi harga, waktu pengerjaan, dan syarat pengiriman.`)
      : (lang === 'en'
        ? `Hello, I would like to ask about the availability of product "${product}". Quantity needed: ___.`
        : `Halo, saya ingin menanyakan ketersediaan produk "${product}". Jumlah kebutuhan: ___.`)));
    // eslint-disable-next-line react-hooks/exhaustive-deps
  }, []);

  // Kategori awal dari alamat: ?category=<slug>, atau ?type=quote = kategori penawaran harga. Pilihan pengunjung tidak ditimpa.
  useEffect(() => {
    if (!categories.length) return;
    const params = new URLSearchParams(window.location.search);
    const wanted = params.get('category') || (params.get('type') === 'quote' ? CONTACT_QUOTE_CATEGORY_SLUG : '');
    if (!wanted) return;
    const hit = categories.find((category) => category.slug === wanted);
    if (hit) setCategoryId((current) => current || String(hit.id));
  }, [categories]);

  const selected = categories.find((category) => String(category.id) === categoryId);
  const helpText = selected ? tr(selected.helpText, lang) : '';
  const fieldError = (key: string) => fieldErrors[key]?.[0];

  async function handleSubmit(e: FormEvent<HTMLFormElement>) {
    e.preventDefault();
    const errors: Record<string, string[]> = {};
    if (!categoryId) errors.categoryId = [s.categoryRequired];
    if (!isEmail(email)) errors.email = [emailError(email, langKey)];
    if (Object.keys(errors).length) {
      setFieldErrors(errors);
      toastWarn(s.checkForm, errors.categoryId?.[0] ?? errors.email?.[0]);
      return;
    }
    setSending(true);
    setFieldErrors({});
    try {
      await api('/contact', {
        method: 'POST',
        body: { categoryId: Number(categoryId), name, email, subject: subject || undefined, message, productSlug: productSlug || undefined },
      });
      setSent(true);
      toastOk(s.sentToast, tr(c.success_body, lang) || s.successBody);
    } catch (err) {
      if (err instanceof ApiError && err.status === 422) setFieldErrors(err.errors);
      toastError(err, s.failedToast);
    } finally {
      setSending(false);
    }
  }

  return (
    <>
      <span className="label label-amber">{tr(c.label, lang)}</span>
      {sent ? (
        <div className="form-success" style={{ marginTop: 24 }}>
          <div className="vm-icon">
            <Icon name="check" size={38} />
          </div>
          <h3 className="h3">{tr(c.success_title, lang) || s.successTitle}</h3>
          <p>{tr(c.success_body, lang) || s.successBody}</p>
        </div>
      ) : (
        <form onSubmit={handleSubmit} className="form" style={{ marginTop: 24 }}>
          <label>
            <span className="label">{s.name}</span>
            <input
              type="text"
              name="name"
              required
              maxLength={120}
              placeholder={s.namePh}
              value={name}
              onChange={(e) => setName(e.target.value)}
            />
            {fieldError('name') && <small className="form-error" role="alert">{fieldError('name')}</small>}
          </label>
          <label>
            <span className="label">{s.email}</span>
            <input
              type="email"
              name="email"
              required
              maxLength={190}
              placeholder="nama@email.com"
              value={email}
              onChange={(e) => setEmail(e.target.value)}
              aria-invalid={!!emailError(email, langKey)}
            />
            {(emailError(email, langKey) || fieldError('email')) && <small className="form-error" role="alert">{emailError(email, langKey) || fieldError('email')}</small>}
          </label>
          <div className={styles.field}>
            <label>
              <span className="label">{s.category}</span>
              <Select
                name="categoryId"
                required
                className={styles.select}
                value={categoryId}
                onChange={(e) => {
                  setCategoryId(e.target.value);
                  setFieldErrors((current) => ({ ...current, categoryId: [] }));
                }}
                aria-invalid={fieldError('categoryId') ? true : undefined}
                aria-describedby={helpText ? `${section.id}-category-help` : undefined}
              >
                <option value="">{s.categoryPh}</option>
                {categories.map((category) => (
                  <option key={category.id} value={category.id}>
                    {tr(category.name, lang)}
                  </option>
                ))}
              </Select>
            </label>
            {fieldError('categoryId') && <small className="form-error" role="alert">{fieldError('categoryId')}</small>}
            {categoriesError && <small className="form-error" role="alert">{s.categoriesFailed}</small>}
            {selected && (helpText || selected.helpUrl) && (
              <p className={styles.help} id={`${section.id}-category-help`}>
                {helpText}
                {selected.helpUrl && (
                  <>
                    {helpText ? ' ' : ''}
                    <SmartLink href={selected.helpUrl} className={styles.helpLink}>
                      {tr(selected.helpLinkLabel, lang) || s.learnMore} <Icon name="arrow" size={14} />
                    </SmartLink>
                  </>
                )}
              </p>
            )}
          </div>
          <label>
            <span className="label">{s.subject}</span>
            <input
              type="text"
              name="subject"
              maxLength={200}
              placeholder={s.subjectPh}
              value={subject}
              onChange={(e) => setSubject(e.target.value)}
            />
            {fieldError('subject') && <small className="form-error" role="alert">{fieldError('subject')}</small>}
          </label>
          <label>
            <span className="label">{s.message}</span>
            <textarea
              name="message"
              rows={4}
              required
              maxLength={5000}
              placeholder={s.messagePh}
              value={message}
              onChange={(e) => setMessage(e.target.value)}
            />
            {fieldError('message') && <small className="form-error" role="alert">{fieldError('message')}</small>}
          </label>
          <button type="submit" className="btn btn-solid" disabled={sending}>
            {sending ? (
              s.sending
            ) : (
              <>
                {s.send} <Icon name="arrow" />
              </>
            )}
          </button>
        </form>
      )}
    </>
  );
}
