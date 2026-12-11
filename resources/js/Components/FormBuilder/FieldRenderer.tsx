import React, { useId, useState } from 'react';
import { FormField } from '@/types';
import { CheckCircle2, Edit2 } from 'lucide-react';
import ImageEditorModal from './ImageEditorModal';
import { fitEditedAttachment, LocalAttachmentImage } from '@/lib/localAttachment';
import { getDateFieldBounds, getDateFieldRangeMode, parseStrictDateInput } from '@/lib/dateFieldBounds';

interface FieldRendererProps {
 field: FormField;
 value: any;
 onChange: (fieldId: number, value: any) => void;
 errors?: Record<string, string>;
 referenceDate?: string | null;
 initialValue?: unknown;
}

export default function FieldRenderer({
 field,
 value,
 onChange,
 errors,
 referenceDate,
 initialValue,
}: FieldRendererProps) {
 const error = errors?.[`form_data.${field.id}`];
 const errorClass = error ? 'border-red-500' : 'border-gray-300';
 const fieldId = useId();
 const labelId = `${fieldId}-label`;
 const errorId = `${fieldId}-error`;
 const isButtonGroup = field.tipe_field === 'radio' || field.tipe_field === 'multi_pilih';
 const describedBy = error ? errorId : undefined;

 const inputA11y = {
  id: fieldId,
  'aria-invalid': !!error,
  'aria-describedby': describedBy,
 };

 const [editorOpen, setEditorOpen] = useState(false);
 const [selectedImageFile, setSelectedImageFile] = useState<File | null>(null);
 const [imageEditWarning, setImageEditWarning] = useState('');

 const renderInput = () => {
 switch (field.tipe_field) {
 case 'teks_pendek':
 return (
 <input
 type="text"
 {...inputA11y}
 className={`w-full border rounded-md p-2 ${errorClass}`}
 value={value || ''}
 onChange={e => onChange(field.id, e.target.value)}
 required={field.wajib}
 />
 );
 case 'teks_panjang':
 return (
 <textarea
 {...inputA11y}
 className={`w-full border rounded-md p-2 ${errorClass}`}
 rows={4}
 value={value || ''}
 onChange={e => onChange(field.id, e.target.value)}
 required={field.wajib}
 />
 );
 case 'angka':
 return (
 <input
 type="number"
 {...inputA11y}
 className={`w-full border rounded-md p-2 ${errorClass}`}
 value={value || ''}
 onChange={e => onChange(field.id, e.target.value)}
 required={field.wajib}
 />
 );
 case 'tanggal': {
 const bounds = getDateFieldBounds(field, referenceDate);
 const dateMode = getDateFieldRangeMode(field);
 const rawValue = value === null || value === undefined ? '' : String(value).trim();
 const rawInitial = initialValue === null || initialValue === undefined ? '' : String(initialValue).trim();
 const normalizedValue = rawValue !== '' ? parseStrictDateInput(rawValue) : null;
 const normalizedInitial = rawInitial !== '' ? parseStrictDateInput(rawInitial) : null;

 const isUntouchedLegacy = Boolean(
   referenceDate
   && normalizedValue
   && normalizedInitial
   && normalizedValue === normalizedInitial
   && ((bounds.minDate && normalizedValue < bounds.minDate) || (bounds.maxDate && normalizedValue > bounds.maxDate))
 );

 const effectiveMin = isUntouchedLegacy ? undefined : bounds.minDate;
 const effectiveMax = isUntouchedLegacy ? undefined : bounds.maxDate;

 return (
 <div className="space-y-1">
 <input
 type="date"
 {...inputA11y}
 className={`w-full border rounded-md p-2 ${errorClass}`}
 value={value || ''}
 min={effectiveMin}
 max={effectiveMax}
 onChange={e => onChange(field.id, e.target.value)}
 onClick={(e) => {
  try {
    e.currentTarget.showPicker?.();
  } catch {
    // Native picker already open or not user-gesture initiated; the icon still works.
  }
 }}
 required={field.wajib}
 />
 {dateMode === 'submission_month' && bounds.maxDateLabel && (
   <p className="text-xs text-amber-700">
     Batas pilihan: sampai akhir bulan pengajuan (maks. {bounds.maxDateLabel}).
   </p>
 )}
 {dateMode === 'future_only' && bounds.minDateLabel && (
   <p className="text-xs text-slate-600">
     Batas pilihan: mulai {bounds.minDateLabel} (bebas pilih bulan).
   </p>
 )}
 {dateMode === 'unrestricted' && (
   <p className="text-xs text-emerald-700">
     Bebas pilih semua tanggal (termasuk tanggal sebelum hari ini).
   </p>
 )}
 </div>
 );
 }

 case 'waktu':
 return (
 <input
 type="time"
 {...inputA11y}
 className={`w-full border rounded-md p-2 ${errorClass}`}
 value={value || ''}
 onChange={e => onChange(field.id, e.target.value)}
 required={field.wajib}
 />
 );
 case 'datetime': {
 const todayDateTime = new Date();
 todayDateTime.setMinutes(todayDateTime.getMinutes() - todayDateTime.getTimezoneOffset());
 const minDateTime = todayDateTime.toISOString().slice(0, 16);

 return (
 <input
 type="datetime-local"
 {...inputA11y}
 className={`w-full border rounded-md p-2 ${errorClass}`}
 value={value || ''}
 min={minDateTime}
 onChange={e => onChange(field.id, e.target.value)}
 onClick={(e) => {
  try {
    e.currentTarget.showPicker?.();
  } catch {
    // Native picker already open or not user-gesture initiated; the icon still works.
  }
 }}
 required={field.wajib}
 />
 );
 }

 case 'dropdown':
 return (
 <select
 {...inputA11y}
 className={`w-full border rounded-md p-2 ${errorClass}`}
 value={value || ''}
 onChange={e => onChange(field.id, e.target.value)}
 required={field.wajib}
 >
 <option value="">Pilih...</option>
 {(field.opsi || []).map((opt, i) => (
 <option key={i} value={opt}>{opt}</option>
 ))}
 </select>
 );
 case 'radio':
 return (
 <div
 role="group"
 aria-labelledby={labelId}
 aria-invalid={!!error}
 aria-describedby={describedBy}
 className="flex flex-wrap justify-center gap-3"
 >
 {(field.opsi || []).map((opt, i) => {
 const isSelected = value === opt;

 return (
 <button
 key={i}
 type="button"
 aria-pressed={isSelected}
 onClick={() => onChange(field.id, opt)}
 className={`flex-1 basis-[150px] max-w-[220px] p-3 border rounded-lg text-center flex flex-col items-center justify-center gap-1 transition-all font-medium text-sm
 ${isSelected ? 'bg-blue-600 border-blue-600 text-white shadow-md' : 
 'bg-white border-blue-600 text-blue-600 hover:bg-blue-50 hover:shadow-sm'}
`}
 >
 {isSelected && <CheckCircle2 className="w-5 h-5" />}
 <span>{opt}</span>
 </button>
 );
 })}
 </div>
 );
 case 'checkbox':
 return (
 <input
 type="checkbox"
 {...inputA11y}
 className="rounded"
 checked={!!value}
 onChange={e => onChange(field.id, e.target.checked)}
 />
 );
 case 'multi_pilih':
 return (
 <div
 role="group"
 aria-labelledby={labelId}
 aria-invalid={!!error}
 aria-describedby={describedBy}
 className="flex flex-wrap justify-center gap-3"
 >
 {(field.opsi || []).map((opt, i) => {
 const current = value || [];
 const isSelected = current.includes(opt);

 return (
 <button
 key={i}
 type="button"
 aria-pressed={isSelected}
 onClick={() => {
 const newValue = isSelected
 ? current.filter((v: string) => v !== opt)
 : [...current, opt];

 onChange(field.id, newValue);
 }}
 className={`flex-1 basis-[150px] max-w-[220px] p-3 border rounded-lg text-center flex flex-col items-center justify-center gap-1 transition-all font-medium text-sm
 ${isSelected ? 'bg-blue-600 border-blue-600 text-white shadow-md' : 
 'bg-white border-blue-600 text-blue-600 hover:bg-blue-50 hover:shadow-sm'}
`}
 >
 {isSelected && <CheckCircle2 className="w-5 h-5" />}
 <span>{opt}</span>
 </button>
 );
 })}
 </div>
 );

 case 'nominal_rp': {
 const displayValue = value ? new Intl.NumberFormat('id-ID').format(Number(value)) : '';

 return (
 <div className="relative">
 <span className="absolute left-3 top-1/2 -translate-y-1/2 text-gray-500">Rp</span>
 <input
 type="text"
 {...inputA11y}
 className={`w-full border rounded-md p-2 pl-10 ${errorClass}`}
 value={displayValue}
 onChange={e => {
 const raw = e.target.value.replace(/\D/g, '');
 onChange(field.id, raw);
 }}
 required={field.wajib}
 />
 </div>
 );
 }

 case 'upload_gambar':
 case 'upload_file':
 return (
 <div className="space-y-2">
 <input
 type="file"
 {...inputA11y}
 className={`w-full ${errorClass}`}
 accept={field.tipe_field === 'upload_gambar' ? 'image/*' : undefined}
 onChange={e => {
 const file = e.target.files?.[0] || null;
 setImageEditWarning('');

 if (field.tipe_field === 'upload_gambar' && file && file.type.startsWith('image/')) {
 setSelectedImageFile(file);
 setEditorOpen(true);
 e.target.value = '';
 } else {
 onChange(field.id, file);
 }
 }}
 required={field.wajib && !value}
 />
 {imageEditWarning && <p role="status" className="text-red-600 text-xs">{imageEditWarning}</p>}
 {field.tipe_field === 'upload_gambar' && value instanceof File && (
 <div className="mt-2 flex items-center gap-3 p-3 border rounded-lg bg-gray-50">
 <div className="w-16 h-16 rounded-md bg-gray-200 overflow-hidden flex items-center justify-center shrink-0">
 <LocalAttachmentImage file={value} alt="Preview" className="w-full h-full object-cover" />
 </div>
 <div className="flex-1 min-w-0">
 <p className="text-sm font-medium text-gray-700 truncate">{value.name}</p>
 <p className="text-xs text-gray-500">{(value.size / 1024).toFixed(1)} KB</p>
 </div>
 <button
 type="button"
 onClick={() => {
 setSelectedImageFile(value);
 setEditorOpen(true);
 }}
 className="p-2 text-blue-600 hover:bg-blue-50 rounded-md transition-colors flex items-center gap-1 text-sm font-medium"
 >
 <Edit2 className="w-4 h-4" />
 Edit
 </button>
 </div>
 )}
 </div>
 );
 default:
 return (
 <input
 type="text"
 {...inputA11y}
 className={`w-full border rounded-md p-2 ${errorClass}`}
 value={value || ''}
 onChange={e => onChange(field.id, e.target.value)}
 />
 );
 }
 };

 if (field.tipe_field === 'info_peraturan') {
 let title = "Informasi Peraturan";
 let content = field.label;
 
 if (field.label.includes(':')) {
 const parts = field.label.split(':');
 title = parts[0].trim();
 content = parts.slice(1).join(':').trim();
 }

 const sentences = content.split(/\.\s+|\n/).filter(s => s.trim().length > 0);

 return (
 <div className="bg-[#fffbeb] border border-[#fde68a] rounded-lg p-4 text-sm text-[#92400e] shadow-sm">
 <div className="flex items-center gap-2 mb-2 font-bold text-[#b45309] text-base">
 <span className="text-lg">⚠️</span>
 <span>{title}</span>
 </div>
 {sentences.length > 1 ? (
 <ol className="list-decimal list-outside ml-5 space-y-1 text-[#92400e]">
 {sentences.map((s, i) => (
 <li key={i}>{s.trim()}{s.trim().endsWith('.') ? '' : '.'}</li>
 ))}
 </ol>
 ) : (
 <p className="text-[#92400e]">{content}</p>
 )}
 </div>
 );
 }

 return (
 <div className={`space-y-1 ${field.parent_field_id ? 'ml-3 sm:ml-6 pl-4 border-l-2 border-orange-400 bg-orange-50/30 p-3 rounded-r-lg -mt-1' : ''}`}>
 <label
 id={labelId}
 htmlFor={isButtonGroup ? undefined : fieldId}
 className="block text-sm font-medium text-gray-700"
 >
 {field.label}
 {field.wajib && <span className="text-red-500 ml-1">*</span>}
 </label>
 {renderInput()}
 {error && <p id={errorId} className="text-red-700 text-xs">{error}</p>}
 
 {selectedImageFile && (
 <ImageEditorModal
 isOpen={editorOpen}
 onClose={() => {
 setEditorOpen(false);

 if (!(value instanceof File)) {
 onChange(field.id, selectedImageFile);
 }
 }}
 imageFile={selectedImageFile}
 onSave={async (editedFile) => {
 let finalFile: File | null = null;

 try {
 finalFile = await fitEditedAttachment(editedFile);
 } catch {
 finalFile = null;
 }

 if (finalFile) {
 setImageEditWarning('');
 onChange(field.id, finalFile);
 } else {
 setImageEditWarning(`Edit ${editedFile.name} melebihi 3MB. Menggunakan gambar asli.`);
 onChange(field.id, selectedImageFile);
 }

 setEditorOpen(false);
 }}
 />
 )}
 </div>
 );
}
