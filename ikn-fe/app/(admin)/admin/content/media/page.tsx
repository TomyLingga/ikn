'use client';

import { useCallback, useEffect, useState } from 'react';
import Spinner from '@/components/Spinner';
import { AdminCard, AdminPageHead } from '@/components/admin/AdminPage';
import FileUploadDropzone from '@/components/admin/FileUploadDropzone/FileUploadDropzone';
import { MediaGrid, MediaUrlForm, Pager } from '@/components/admin/cms';
import { useLang } from '@/components/LanguageProvider';
import { api, apiPaged, ApiError, errorMessage, uploadMedia } from '@/lib/api';
import type { MediaItem, PagedMeta } from '@/lib/cms';
import { confirmDialog } from '@/components/ConfirmDialog';
import { FileLink } from '@/components/FileViewer';
import { toastError, toastInfo, toastOk } from '@/components/Toast';

type MediaFilter = '' | 'image' | 'video' | 'document';

// Media library: paginated grid of uploaded files (GET /admin/media), upload, delete, copy URL.
export default function AdminMediaLibrary() {
  const { lang } = useLang();
  const t = (id: string, en: string) => (lang === 'en' ? en : id);
  const [filter, setFilter] = useState<MediaFilter>('');
  const [page, setPage] = useState(1);
  const [search, setSearch] = useState('');
  const [query, setQuery] = useState('');
  const [items, setItems] = useState<MediaItem[]>([]);
  const [meta, setMeta] = useState<PagedMeta>({ page: 1, perPage: 30, total: 0, lastPage: 1 });
  const [loading, setLoading] = useState(true);
  const [uploading, setUploading] = useState(false);
  const [error, setError] = useState('');

  const load = useCallback(async () => {
    setLoading(true);
    setError('');
    try {
      const q = query ? `&q=${encodeURIComponent(query)}` : '';
      const result = await apiPaged<MediaItem>(`/admin/media?type=${filter}&page=${page}&perPage=30${q}`);
      setItems(result.items);
      setMeta(result.meta);
    } catch (err) {
      setError(errorMessage(err));
    } finally {
      setLoading(false);
    }
  }, [filter, page, query]);

  useEffect(() => {
    void load();
  }, [load]);

  async function upload(file: File) {
    setUploading(true);
    try {
      const collection = file.type.startsWith('image/') ? 'general' : 'documents';
      const media = await uploadMedia(file, collection);
      toastOk(t('Berkas diunggah', 'File uploaded'), media.originalName);
      if (page !== 1) setPage(1);
      else await load();
    } catch (err) {
      toastError(err, t('Gagal mengunggah berkas', 'Upload failed'));
    } finally {
      setUploading(false);
    }
  }

  async function remove(item: MediaItem) {
    if (!await confirmDialog(t(`Hapus berkas "${item.originalName}"?`, `Delete file "${item.originalName}"?`))) return;
    try {
      await api(`/admin/media/${item.id}`, { method: 'DELETE' });
      toastOk(t('Berkas dihapus', 'File deleted'), item.originalName);
      await load();
    } catch (err) {
      if (err instanceof ApiError && err.status === 409 && err.code === 'MEDIA_IN_USE') {
        toastError(
          t(
            'Lepaskan berkas dari halaman/berita/galeri yang memakainya sebelum menghapus.',
            'Detach the file from the pages/posts/gallery items that use it before deleting.',
          ),
          err.message,
        );
      } else {
        toastError(err);
      }
    }
  }

  async function copyUrl(item: MediaItem) {
    try {
      await navigator.clipboard.writeText(item.url);
      toastInfo(t('URL disalin', 'URL copied'), item.originalName);
    } catch {
      toastError(t('Salin manual dari tombol Buka.', 'Copy it manually from the Open button.'), t('Tidak dapat menyalin URL', 'Could not copy the URL'));
    }
  }

  const filters: Array<{ value: MediaFilter; label: string }> = [
    { value: '', label: t('Semua', 'All') },
    { value: 'image', label: t('Gambar', 'Images') },
    { value: 'video', label: t('Video', 'Videos') },
    { value: 'document', label: t('Dokumen', 'Documents') },
  ];

  return (
    <div>
      <AdminPageHead
        title={t('Video & Gambar', 'Media Library')}
        desc={t(
          'Semua berkas yang dipakai halaman, berita, galeri, sertifikat, dan brosur.',
          'All files used by pages, posts, gallery, certificates, and brochures.',
        )}
      />

      {error && <p className="form-error">{error}</p>}

      <div style={{ marginBottom: 22 }}>
        <AdminCard title={t('Unggah berkas baru', 'Upload a new file')}>
          <FileUploadDropzone
            label=""
            accept="image/*,.pdf,application/pdf"
            selectedFile={null}
            onFileSelect={(file) => {
              if (file && !uploading) void upload(file);
            }}
            helperText={
              uploading
                ? t('Mengunggah...', 'Uploading...')
                : t('Gambar (JPG, PNG, WebP, GIF, SVG) atau dokumen PDF.', 'Images (JPG, PNG, WebP, GIF, SVG) or PDF documents.')
            }
          />
        </AdminCard>
      </div>

      <div style={{ marginBottom: 22 }}>
        <AdminCard title={t('Tautkan dari URL (tanpa unggah)', 'Link from a URL (no upload)')}>
          <MediaUrlForm
            onDone={() => {
              setPage(1);
              void load();
            }}
          />
        </AdminCard>
      </div>

      <div className="admin-toolbar">
        <div className="filter-pill-group" style={{ marginBottom: 0 }}>
          {filters.map((f) => (
            <button
              key={f.value || 'all'}
              type="button"
              className={`filter-pill${filter === f.value ? ' is-active' : ''}`}
              onClick={() => {
                setFilter(f.value);
                setPage(1);
              }}
            >
              {f.label}
            </button>
          ))}
        </div>
        <div className="admin-search">
          <input
            value={search}
            placeholder={t('Cari nama berkas...', 'Search file name...')}
            onChange={(e) => setSearch(e.target.value)}
            onKeyDown={(e) => {
              if (e.key === 'Enter') {
                setPage(1);
                setQuery(search.trim());
              }
            }}
          />
        </div>
        <span className="admin-result-count">
          {meta.total} {t('berkas', 'files')}
        </span>
      </div>

      {loading ? (
        <div className="admin-empty admin-loading"><Spinner block size={30} label={t('Memuat media...', 'Loading media...')} /></div>
      ) : (
        <MediaGrid
          items={items}
          empty={t('Belum ada berkas.', 'No files yet.')}
          actions={(item) => (
            <>
              <button type="button" className="row-act" onClick={() => void copyUrl(item)}>
                {t('Salin URL', 'Copy URL')}
              </button>
              <FileLink file={{ url: item.url, name: item.originalName, mime: item.mime, embedUrl: item.embedUrl, provider: item.provider }} className="row-act">
                {t('Buka', 'Open')}
              </FileLink>
              <button type="button" className="row-act row-act-danger" onClick={() => void remove(item)}>
                {t('Hapus', 'Delete')}
              </button>
            </>
          )}
        />
      )}

      <Pager meta={meta} onPage={setPage} disabled={loading} />
    </div>
  );
}
