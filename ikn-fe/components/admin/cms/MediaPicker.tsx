'use client';

import { useEffect, useRef, useState, type ReactNode } from 'react';
import Icon from '@/components/Icon';
import Spinner from '@/components/Spinner';
import AdminModal from '@/components/admin/AdminModal';
import { useLang } from '@/components/LanguageProvider';
import { apiPaged, errorMessage, uploadMedia } from '@/lib/api';
import type { MediaFrame, MediaItem, MediaSummary, PagedMeta } from '@/lib/cms';
import MediaGrid, { formatBytes, isImageMedia } from './MediaGrid';
import MediaUrlForm from './MediaUrlForm';
import FrameEditor from './FrameEditor';
import { frameSummary } from '@/lib/media-frame';
import Pager from './Pager';
import { mediaId, mediaSummary, type MediaValue } from './schema';
import { FileLink } from '@/components/FileViewer';
import { toastError, toastOk } from '@/components/Toast';

export type MediaKind = 'image' | 'document' | 'video' | 'visual';

const ACCEPT_ATTR: Record<MediaKind, string> = {
  image: 'image/*',
  document: '.pdf,application/pdf',
  video: 'video/mp4,video/webm',
  visual: 'image/*,video/mp4,video/webm', // gambar atau video (kepala halaman)
};

const isVideoMedia = (media: { mime: string }) => media.mime.startsWith('video/');

// Media field: shows the current file, uploads a new one, or picks from the library.
// `value` may be a hydrated summary, `{ id }`, a raw id, or null; onChange gives the summary.
interface MediaPickerProps {
  label?: string;
  value: MediaValue;
  onChange: (media: MediaSummary | null) => void;
  accept?: MediaKind;
  /** Bingkai pemakaian ini (A-93); onFrameChange diisi = tombol "Atur bingkai" muncul untuk gambar/video. */
  frame?: MediaFrame | null;
  onFrameChange?: (frame: MediaFrame | null) => void;
  collection?: string;
  error?: string;
  required?: boolean;
  hint?: string;
}

export default function MediaPicker({
  label,
  value,
  onChange,
  accept = 'image',
  collection = 'general',
  error,
  required = false,
  hint,
  frame,
  onFrameChange,
}: MediaPickerProps) {
  const { lang } = useLang();
  const inputRef = useRef<HTMLInputElement>(null);
  const [uploading, setUploading] = useState(false);
  const [libraryOpen, setLibraryOpen] = useState(false);
  const [urlOpen, setUrlOpen] = useState(false);
  const [frameOpen, setFrameOpen] = useState(false);
  const id = mediaId(value);
  const summary = mediaSummary(value);
  const t = (idText: string, en: string) => (lang === 'en' ? en : idText);

  async function handleFile(file: File) {
    setUploading(true);
    try {
      const media = await uploadMedia(file, collection);
      toastOk(t('Berkas diunggah', 'File uploaded'), media.originalName);
      onChange(media);
    } catch (err) {
      toastError(err);
    } finally {
      setUploading(false);
    }
  }

  let preview: ReactNode;
  if (summary && isImageMedia(summary)) {
    // eslint-disable-next-line @next/next/no-img-element
    preview = <img className="admin-image-preview" src={summary.url} alt={summary.originalName} />;
  } else if (summary && isVideoMedia(summary) && summary.embedUrl) {
    // Video dari URL: gambar pratinjau penyedia bila ada (YouTube/Drive), selain itu ikon video.
    preview = summary.thumbnailUrl ? (
      // eslint-disable-next-line @next/next/no-img-element
      <img className="admin-image-preview" src={summary.thumbnailUrl} alt={summary.originalName} />
    ) : (
      <div className="admin-image-placeholder">
        <Icon name="video" size={22} />
        <span>{summary.originalName}</span>
      </div>
    );
  } else if (summary && isVideoMedia(summary)) {
    preview = <video className="admin-image-preview" src={summary.url} muted controls preload="metadata" />;
  } else if (id) {
    preview = (
      <div className="admin-image-placeholder">
        <Icon name="quote" size={22} />
        <span>{summary ? summary.originalName : `#${id}`}</span>
      </div>
    );
  } else {
    preview = (
      <div className="admin-image-placeholder">
        <Icon name="image" size={22} />
        <span>{t('Belum ada berkas', 'No file yet')}</span>
      </div>
    );
  }

  return (
    <div className="cms-field">
      {label && (
        <span className="field-label">
          {label}
          {required && <span className="cms-req">*</span>}
        </span>
      )}
      <div className="admin-image-box">
        <div className="admin-image-preview-wrap">{preview}</div>
        <div className="admin-image-actions">
          {summary ? (
            <p className="admin-field-hint">
              <FileLink file={{ url: summary.url, name: summary.originalName, mime: summary.mime, embedUrl: summary.embedUrl, provider: summary.provider }} className="cms-link">
                {summary.originalName}
              </FileLink>{' '}
              · {summary.provider ? t('Tautan', 'Link') : formatBytes(summary.size)} · #{summary.id}
            </p>
          ) : id ? (
            <p className="admin-field-hint">Media #{id}</p>
          ) : hint ? (
            <p className="admin-field-hint">{hint}</p>
          ) : null}
          <div className="admin-image-buttons">
            <button
              type="button"
              className="btn btn-line btn-sm"
              disabled={uploading}
              onClick={() => inputRef.current?.click()}
            >
              {uploading ? t('Mengunggah...', 'Uploading...') : t('Unggah', 'Upload')}
            </button>
            <button type="button" className="btn btn-line btn-sm" onClick={() => setLibraryOpen(true)}>
              {t('Pilih dari media', 'Choose from library')}
            </button>
            {accept !== 'document' && (
              <button type="button" className="btn btn-line btn-sm" aria-expanded={urlOpen} onClick={() => setUrlOpen((v) => !v)}>
                {t('Dari URL', 'From URL')}
              </button>
            )}
            {onFrameChange && summary && (isImageMedia(summary) || isVideoMedia(summary)) && (
              <button type="button" className="btn btn-line btn-sm" onClick={() => setFrameOpen(true)}>
                {isVideoMedia(summary) ? t('Atur bingkai & durasi', 'Adjust framing & duration') : t('Atur bingkai', 'Adjust framing')}
              </button>
            )}
            {id && (
              <button type="button" className="row-act row-act-danger" onClick={() => onChange(null)}>
                {t('Hapus', 'Remove')}
              </button>
            )}
          </div>
          {frame && <small className="frame-badge">{t('Bingkai', 'Framing')}: {frameSummary(frame, lang)}</small>}
          {error && <small className="cms-field-error">{error}</small>}
        </div>
      </div>
      {frameOpen && summary && onFrameChange && (
        <FrameEditor
          media={summary}
          value={frame}
          onClose={() => setFrameOpen(false)}
          onSave={(next) => {
            onFrameChange(next);
            setFrameOpen(false);
          }}
        />
      )}
      {urlOpen && (
        <MediaUrlForm
          kind={accept === 'image' ? 'image' : accept === 'video' ? 'video' : 'auto'}
          collection={collection}
          onCancel={() => setUrlOpen(false)}
          onDone={(media) => {
            onChange(media);
            setUrlOpen(false);
          }}
        />
      )}
      <input
        ref={inputRef}
        type="file"
        accept={ACCEPT_ATTR[accept]}
        className="sr-only"
        tabIndex={-1}
        onChange={(e) => {
          const file = e.target.files?.[0];
          if (file) void handleFile(file);
          e.target.value = '';
        }}
      />
      {libraryOpen && (
        <MediaLibraryModal
          accept={accept}
          selectedId={id}
          onClose={() => setLibraryOpen(false)}
          onPick={(media) => {
            onChange(media);
            setLibraryOpen(false);
          }}
        />
      )}
    </div>
  );
}

// Paginated library grid (GET /admin/media?type=&perPage=60&page=).
interface MediaLibraryModalProps {
  accept: MediaKind;
  selectedId: number | null;
  onPick: (media: MediaItem) => void;
  onClose: () => void;
}

export function MediaLibraryModal({ accept, selectedId, onPick, onClose }: MediaLibraryModalProps) {
  const { lang } = useLang();
  const [items, setItems] = useState<MediaItem[]>([]);
  const [meta, setMeta] = useState<PagedMeta>({ page: 1, perPage: 60, total: 0, lastPage: 1 });
  const [page, setPage] = useState(1);
  const [query, setQuery] = useState('');
  const [search, setSearch] = useState('');
  const [loading, setLoading] = useState(true);
  const [error, setError] = useState('');
  const t = (idText: string, en: string) => (lang === 'en' ? en : idText);

  useEffect(() => {
    let cancelled = false;
    setLoading(true);
    setError('');
    const q = query ? `&q=${encodeURIComponent(query)}` : '';
    apiPaged<MediaItem>(`/admin/media?type=${accept}&perPage=60&page=${page}${q}`)
      .then((result) => {
        if (cancelled) return;
        setItems(result.items);
        setMeta(result.meta);
      })
      .catch((err: unknown) => {
        if (!cancelled) setError(errorMessage(err));
      })
      .finally(() => {
        if (!cancelled) setLoading(false);
      });
    return () => {
      cancelled = true;
    };
  }, [accept, page, query]);

  function runSearch() {
    setPage(1);
    setQuery(search.trim());
  }

  return (
    <AdminModal title={t('Pilih dari media', 'Choose from media library')} onClose={onClose} width={960}>
      <div className="media-modal-body">
        <div className="admin-toolbar" style={{ marginBottom: 0 }}>
          <div className="admin-search">
            <input
              value={search}
              placeholder={t('Cari nama berkas...', 'Search file name...')}
              onChange={(e) => setSearch(e.target.value)}
              onKeyDown={(e) => {
                if (e.key === 'Enter') {
                  e.preventDefault();
                  runSearch();
                }
              }}
            />
          </div>
          <button type="button" className="btn btn-line btn-sm" onClick={runSearch}>
            {t('Cari', 'Search')}
          </button>
          <span className="admin-result-count">
            {meta.total} {t('berkas', 'files')}
          </span>
        </div>
        {error && <p className="form-error">{error}</p>}
        {loading ? (
          <div className="admin-empty admin-loading"><Spinner block size={30} label={t('Memuat media...', 'Loading media...')} /></div>
        ) : (
          <MediaGrid
            items={items}
            selectedId={selectedId}
            onSelect={onPick}
            empty={t('Belum ada media yang cocok.', 'No matching media.')}
          />
        )}
        <Pager meta={meta} onPage={setPage} disabled={loading} />
      </div>
    </AdminModal>
  );
}
