import { useCallback } from 'react';

export function LocalAttachmentImage({ file, alt, className }: { file: File; alt: string; className: string }) {
  const attachImage = useCallback((image: HTMLImageElement | null) => {
    if (!image) return;
    const url = URL.createObjectURL(file);
    image.src = url;

    return () => URL.revokeObjectURL(url);
  }, [file]);

  return <img ref={attachImage} alt={alt} className={className} />;
}

export const MAX_ATTACHMENT_BYTES = 3 * 1024 * 1024;

export const MAX_TICKET_ATTACHMENTS = 3;

export const TICKET_ATTACHMENT_ACCEPT = '.jpg,.jpeg,.png,.webp,.pdf,.doc,.docx,.xls,.xlsx,.ppt,.pptx,.csv,.rtf,.odt,.ods,.odp,.zip';

export const TICKET_ATTACHMENT_EXTENSIONS = new Set([
  'jpg',
  'jpeg',
  'png',
  'webp',
  'pdf',
  'doc',
  'docx',
  'xls',
  'xlsx',
  'ppt',
  'pptx',
  'csv',
  'rtf',
  'odt',
  'ods',
  'odp',
  'zip',
]);

export const TICKET_IMAGE_EXTENSIONS = new Set(['jpg', 'jpeg', 'png', 'webp']);

export interface TicketAttachmentValidationResult {
  nextFiles: File[];
  addedCount: number;
  warning: string;
}

export function getFirstFieldError(
  errors: Record<string, string | undefined>,
  prefix: string
): string | undefined {
  if (errors[prefix]) return errors[prefix];

  const dottedPrefix = `${prefix}.`;
  const matchedKey = Object.keys(errors).find((key) => key.startsWith(dottedPrefix) && Boolean(errors[key]));

  return matchedKey ? errors[matchedKey] : undefined;
}

export interface AxiosErrorPayload {
  error?: string;
  message?: string;
  errors?: Record<string, string | string[]>;
}

function firstValidationText(entry: string | string[] | undefined): string | undefined {
  const candidate = Array.isArray(entry) ? entry[0] : entry;

  return candidate && candidate.trim() ? candidate : undefined;
}

export function extractAxiosErrorMessage(
  payload: AxiosErrorPayload | undefined,
  fallback: string
): string {
  if (!payload) return fallback;

  if (payload.errors) {
    const attachmentError = firstValidationText(payload.errors.attachment);

    if (attachmentError) return attachmentError;

    for (const value of Object.values(payload.errors)) {
      const first = firstValidationText(value);

      if (first) return first;
    }
  }

  if (payload.error && payload.error.trim()) {
    return payload.error;
  }

  if (payload.message && payload.message.trim()) {
    return payload.message;
  }

  return fallback;
}

export function hasDraggedFiles(dataTransfer: DataTransfer | null | undefined): boolean {
  return Boolean(dataTransfer && Array.from(dataTransfer.types || []).includes('Files'));
}

export function validateTicketAttachments(
  incoming: File[],
  existing: File[],
  options?: { maxFiles?: number; maxBytes?: number; allowedExtensions?: Set<string> }
): TicketAttachmentValidationResult {
  const maxFiles = options?.maxFiles ?? MAX_TICKET_ATTACHMENTS;
  const maxBytes = options?.maxBytes ?? MAX_ATTACHMENT_BYTES;
  const allowedExtensions = options?.allowedExtensions ?? TICKET_ATTACHMENT_EXTENSIONS;
  const nextFiles = [...existing];
  const issues: string[] = [];
  let addedCount = 0;

  for (const file of incoming) {
    if (nextFiles.length >= maxFiles) {
      issues.push(`Maksimal hanya ${maxFiles} lampiran.`);
      break;
    }

    const ext = file.name.split('.').pop()?.toLowerCase() || '';

    if (!allowedExtensions.has(ext)) {
      issues.push(`${file.name}: format tidak didukung.`);
      continue;
    }

    if (file.size > maxBytes) {
      issues.push(`${file.name} melebihi 3MB.`);
      continue;
    }

    nextFiles.push(file);
    addedCount += 1;
  }

  return { nextFiles, addedCount, warning: issues[0] ?? '' };
}

export function extractPastedFiles(clipboardData: DataTransfer | null | undefined): File[] {
  if (!clipboardData) return [];

  const rawFiles: File[] = [];

  if (clipboardData.items && clipboardData.items.length > 0) {
    for (const item of Array.from(clipboardData.items)) {
      if (item.kind !== 'file') continue;
      const file = item.getAsFile();

      if (file) rawFiles.push(file);
    }
  } else {
    rawFiles.push(...Array.from(clipboardData.files || []));
  }

  const stamp = Date.now();

  return rawFiles.map((file, idx) => {
    const hasExtension = /\.[a-z0-9]+$/i.test(file.name || '');

    if (file.name && hasExtension) {
      return file;
    }

    const ext = file.type === 'image/jpeg'
      ? 'jpg'
      : file.type === 'image/webp'
        ? 'webp'
        : 'png';

    return new File([file], `screenshot-${stamp}-${idx}.${ext}`, {
      type: file.type || 'image/png',
    });
  });
}

export async function fitEditedAttachment(file: File): Promise<File | null> {
  const name = file.name.replace(/\.(jpe?g|webp|gif)$/i, '.png');

  if (file.size <= MAX_ATTACHMENT_BYTES) return new File([file], name, { type: 'image/png' });

  const image = await createImageBitmap(file);

  try {
    const canvas = document.createElement('canvas');
    const context = canvas.getContext('2d');

    if (!context) return null;

    canvas.width = image.width;
    canvas.height = image.height;

    do {
      canvas.width = Math.max(1, Math.floor(canvas.width * 0.7));
      canvas.height = Math.max(1, Math.floor(canvas.height * 0.7));
      context.drawImage(image, 0, 0, canvas.width, canvas.height);
      const blob = await new Promise<Blob | null>((resolve) => canvas.toBlob(resolve, 'image/png'));

      if (!blob) return null;

      if (blob.size <= MAX_ATTACHMENT_BYTES) return new File([blob], name, { type: 'image/png' });
    } while (canvas.width > 1 || canvas.height > 1);

    return null;
  } finally {
    image.close();
  }
}
