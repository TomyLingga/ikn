'use client';

import { useRef } from 'react';
import type { MouseEvent } from 'react';

/**
 * Tutup modal lewat klik di latar hanya bila mouse ditekan DAN dilepas di latar itu sendiri.
 *
 * Tanpa ini, menyeret untuk memblok teks dari dalam modal lalu melepas tombol mouse di luar kotak modal menghasilkan
 * peristiwa `click` pada latar (leluhur bersama titik tekan dan titik lepas), sehingga modal tertutup dan isian hilang.
 * Pakai dengan menyebar hasilnya ke elemen latar: `<div className="backdrop" {...useBackdropClose(onClose)}>`.
 */
export function useBackdropClose(onClose: () => void) {
  const pressedOnBackdrop = useRef(false);

  return {
    onMouseDown: (event: MouseEvent<HTMLElement>) => {
      pressedOnBackdrop.current = event.target === event.currentTarget;
    },
    onClick: (event: MouseEvent<HTMLElement>) => {
      const close = pressedOnBackdrop.current && event.target === event.currentTarget;
      pressedOnBackdrop.current = false;
      if (close) onClose();
    },
  };
}
