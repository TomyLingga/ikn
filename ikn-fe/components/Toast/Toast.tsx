'use client';

import { useCallback, useEffect, useRef, useState } from 'react';
import { useRouter } from 'next/navigation';
import Icon from '@/components/Icon';
import { ApiError, errorMessage } from '@/lib/api';
import type { IconName } from '@/lib/types';
import styles from './Toast.module.css';

/** `brand` = notifikasi lonceng (warna aksen situs); empat lainnya = status hasil aksi. */
export type ToastTone = 'info' | 'success' | 'warning' | 'danger' | 'brand';

export interface ToastOptions {
  title: string;
  body?: string;
  /** Path tujuan saat toast diklik (router Next). */
  href?: string;
  /** Bawaan mengikuti nada: centang, silang, segitiga, info, lonceng. */
  icon?: IconName;
  /** Bawaan `brand`. */
  tone?: ToastTone;
  /** Lama tampil dalam milidetik; bawaan mengikuti nada (galat paling lama). */
  duration?: number;
  /** Dipanggil saat toast diklik, sebelum pindah halaman (mis. menandai notifikasi dibaca). */
  onClick?: () => void;
}

type ToastItem = ToastOptions & { id: number };

const DURATION_MS: Record<ToastTone, number> = { success: 4500, info: 5000, brand: 6000, warning: 6500, danger: 8000 };
const TONE_ICON: Record<ToastTone, IconName> = { success: 'checkCircle', info: 'info', brand: 'bell', warning: 'alert', danger: 'cancelCircle' };
// Setelah dijeda (hover/fokus/tab tersembunyi), toast tidak langsung hilang begitu dilepas.
const MIN_RESUME_MS = 1500;
const EXIT_MS = 200;
const MAX_VISIBLE = 4;

let nextId = 1;
// null = kosongkan semua toast (dismissToasts).
let listener: ((item: ToastItem | null) => void) | null = null;

/**
 * Tampilkan toast di pojok kanan atas (di bawah top bar) dari komponen klien mana pun.
 * ToastHost (dipasang sekali di root layout) yang merendernya; tanpa host, panggilan diabaikan.
 * Hasil aksi (simpan, kirim, hapus, dst.) memakai helper toastOk/toastError/toastWarn/toastInfo.
 */
export function toast(options: ToastOptions): void {
  listener?.({ ...options, id: nextId++ });
}

/** Aksi berhasil. */
export function toastOk(title: string, body?: string): void {
  toast({ title, body, tone: 'success' });
}

/**
 * Aksi gagal. `error` boleh nilai yang dilempar (pesan diambil lewat errorMessage) atau teks siap tampil.
 * Dengan `title`, pesan galat menjadi baris kedua: toastError(err, 'Gagal menyimpan').
 */
export function toastError(error: unknown, title?: string): void {
  // Pesan validasi server kadang diawali nama field berhuruf kecil ("nama kategori wajib diisi"): kapitalkan awalnya.
  const raw = typeof error === 'string' ? error : errorMessage(error);
  const message = raw.charAt(0).toUpperCase() + raw.slice(1);
  // Unggahan yang dibatalkan pengguna bukan kegagalan: cukup informasi.
  if (error instanceof ApiError && error.code === 'UPLOAD_ABORTED') {
    toast({ title: message, tone: 'info' });
    return;
  }
  toast(title ? { title, body: message, tone: 'danger' } : { title: message, tone: 'danger' });
}

/** Peringatan: aksi jalan tetapi ada yang perlu diperhatikan, atau isian belum lengkap. */
export function toastWarn(title: string, body?: string): void {
  toast({ title, body, tone: 'warning' });
}

/** Informasi netral (mis. "Tidak ada perubahan"). */
export function toastInfo(title: string, body?: string): void {
  toast({ title, body, tone: 'info' });
}

/** Tutup semua toast sekaligus (mis. saat panel lonceng dibuka, agar daftar notifikasi tidak tertutup). */
export function dismissToasts(): void {
  listener?.(null);
}

function ToastCard({ item, closeLabel, onDone }: { item: ToastItem; closeLabel: string; onDone: (id: number) => void }) {
  const router = useRouter();
  const tone: ToastTone = item.tone || 'brand';
  const duration = item.duration ?? DURATION_MS[tone];
  const [leaving, setLeaving] = useState(false);
  const timer = useRef<number | null>(null);
  const remaining = useRef(duration);
  const startedAt = useRef(0);
  const bar = useRef<HTMLSpanElement>(null);

  // Bilah waktu mengikuti hitung mundur yang sama: digambar pada sisa waktu, lalu menyusut sampai habis bila berjalan.
  const drawBar = useCallback(
    (running: boolean) => {
      const el = bar.current;
      if (!el) return;
      el.style.transition = 'none';
      el.style.transform = `scaleX(${Math.max(0, Math.min(1, remaining.current / duration))})`;
      if (!running) return;
      void el.offsetWidth; // paksa reflow agar transisi mulai dari posisi di atas
      el.style.transition = `transform ${remaining.current}ms linear`;
      el.style.transform = 'scaleX(0)';
    },
    [duration],
  );

  const close = useCallback(() => {
    if (timer.current !== null) window.clearTimeout(timer.current);
    timer.current = null;
    setLeaving(true);
    window.setTimeout(() => onDone(item.id), EXIT_MS);
  }, [item.id, onDone]);

  const pause = useCallback(() => {
    if (timer.current === null) return;
    window.clearTimeout(timer.current);
    timer.current = null;
    remaining.current -= Date.now() - startedAt.current;
    drawBar(false);
  }, [drawBar]);

  const resume = useCallback(() => {
    if (timer.current !== null || document.hidden) return;
    startedAt.current = Date.now();
    remaining.current = Math.min(duration, Math.max(remaining.current, MIN_RESUME_MS));
    timer.current = window.setTimeout(close, remaining.current);
    drawBar(true);
  }, [close, drawBar, duration]);

  // Hitung mundur berjalan hanya selagi tab terlihat, agar toast tidak lewat tanpa terbaca.
  useEffect(() => {
    const onVisibility = () => (document.hidden ? pause() : resume());
    resume();
    document.addEventListener('visibilitychange', onVisibility);
    return () => {
      document.removeEventListener('visibilitychange', onVisibility);
      if (timer.current !== null) window.clearTimeout(timer.current);
      timer.current = null;
    };
  }, [pause, resume]);

  function activate() {
    item.onClick?.();
    if (item.href) router.push(item.href);
    close();
  }

  const content = (
    <>
      <span className={styles.icon}>
        <Icon name={item.icon || TONE_ICON[tone]} size={19} strokeWidth={2} />
      </span>
      <span className={styles.text}>
        <strong>{item.title}</strong>
        {item.body && <span>{item.body}</span>}
      </span>
    </>
  );

  return (
    <div
      className={`${styles.toast} ${styles[tone]} ${leaving ? styles.leaving : ''}`}
      role={tone === 'danger' ? 'alert' : undefined}
      onMouseEnter={pause}
      onMouseLeave={resume}
      onFocus={pause}
      onBlur={resume}
    >
      {item.href || item.onClick ? (
        <button type="button" className={styles.main} onClick={activate}>
          {content}
        </button>
      ) : (
        <div className={styles.main}>{content}</div>
      )}
      <button type="button" className={styles.close} aria-label={closeLabel} onClick={close}>
        <Icon name="close" size={15} strokeWidth={2} />
      </button>
      <span className={styles.track} aria-hidden="true">
        <span ref={bar} className={styles.bar} />
      </span>
    </div>
  );
}

// Toast yang sama persis (mis. klik Simpan dua kali) menggantikan yang lama, bukan menumpuk.
const sameToast = (a: ToastItem, b: ToastItem) => a.title === b.title && a.body === b.body && (a.tone || 'brand') === (b.tone || 'brand') && a.href === b.href;

export default function ToastHost() {
  const [items, setItems] = useState<ToastItem[]>([]);
  const [lang, setLang] = useState<'id' | 'en'>('id');

  useEffect(() => {
    listener = (item) => {
      if (!item) {
        setItems([]);
        return;
      }
      setLang(document.documentElement.getAttribute('lang') === 'en' ? 'en' : 'id');
      setItems((prev) => [...prev.filter((existing) => !sameToast(existing, item)), item]);
    };
    return () => {
      listener = null;
    };
  }, []);

  const remove = useCallback((id: number) => setItems((prev) => prev.filter((item) => item.id !== id)), []);

  // Wadah selalu ada agar pembaca layar mengumumkan toast yang masuk; sisanya antre sampai ada tempat.
  return (
    <div className={styles.stack} role="status" aria-live="polite">
      {items.slice(0, MAX_VISIBLE).map((item) => (
        <ToastCard key={item.id} item={item} closeLabel={lang === 'en' ? 'Dismiss' : 'Tutup'} onDone={remove} />
      ))}
    </div>
  );
}
