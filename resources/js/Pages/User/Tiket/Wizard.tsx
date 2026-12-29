import React, { useState, useEffect } from 'react';
import { Head, Link, useForm } from '@inertiajs/react';
import UserLayout from '@/Layouts/UserLayout';
import { Stepper } from '@/Components/Stepper';
import { Button } from '@/Components/ui/button';
import { Card, CardContent, CardHeader, CardTitle, CardDescription } from '@/Components/ui/card';
import { Label } from '@/Components/ui/label';
import { RadioCardGrid } from '@/Components/RadioCardGrid';
import { useDependentDropdown } from '@/hooks/useDependentDropdown';
import DynamicField, { normalizeOption } from '@/Components/DynamicForm/DynamicField';
import { validateDateFieldValue } from '@/lib/dateFieldBounds';
import axios from 'axios';
import { FormField as FormFieldType } from '@/types';
import { FileDropzone } from '@/Components/FileDropzone';
import {
  TICKET_ATTACHMENT_ACCEPT,
  TICKET_ATTACHMENT_EXTENSIONS,
  TICKET_IMAGE_EXTENSIONS,
  getFirstFieldError,
} from '@/lib/localAttachment';
import { Trash2, FileText, CheckCircle2, AlertCircle, Info, Layers } from 'lucide-react';
import Swal from 'sweetalert2';
import { motion, AnimatePresence } from 'framer-motion';

const STEPS = [
  { label: 'Pilih Layanan', description: 'Kanal layanan dan jenis layanan' },
  { label: 'Isi Form', description: 'Formulir layanan' },
  { label: 'Lampiran', description: 'Unggah dokumen pendukung' },
  { label: 'Tinjau & Kirim', description: 'Periksa dan kirim tiket' },
];

interface WizardProps {
  unitList: any[];
}

const stepVariants = {
  enter: (direction: number) => ({
    x: direction > 0 ? 50 : -50,
    opacity: 0,
  }),
  center: {
    x: 0,
    opacity: 1,
  },
  exit: (direction: number) => ({
    x: direction < 0 ? 50 : -50,
    opacity: 0,
  }),
};

export default function Wizard({ unitList }: WizardProps) {
  const [activeStep, setActiveStep] = useState(0);
  const [direction, setDirection] = useState(1);
  const [formFields, setFormFields] = useState<FormFieldType[]>([]);
  const [fieldsLoading, setFieldsLoading] = useState(false);
  const [fieldsError, setFieldsError] = useState(false);
  const [fieldsReloadKey, setFieldsReloadKey] = useState(0);
  const [canSubmit, setCanSubmit] = useState(false);

  const { data, setData, post, transform, processing, errors, setError, clearErrors } = useForm({
    unit_id: '',
    sub_unit_id: '',
    // SAFETY: form_data is initially empty and will be populated with field answers keyed by field ID.
    form_data: {} as Record<string, string | number | boolean | string[] | null>,
    // SAFETY: attachments maps field ID to array of uploaded files.
    attachments: {} as Record<string, File[]>,
    // SAFETY: general_attachments is an empty array for additional uploaded files.
    general_attachments: [] as File[],
  });

  const subUnits = useDependentDropdown(route('api.sub-units', { unitId: '{id}' }));

  useEffect(() => {
    if (data.unit_id) {
      subUnits.load(data.unit_id);
    }
  }, [data.unit_id]);

  useEffect(() => {
    // Respons layanan sebelumnya yang datang terlambat tidak boleh menimpa form layanan aktif.
    let isCurrent = true;
    setFieldsError(false);

    if (data.sub_unit_id) {
      setFieldsLoading(true);
      axios.get(route('api.form-fields', { subUnitId: data.sub_unit_id }), {
        headers: { 'Cache-Control': 'no-cache', 'Pragma': 'no-cache' },
        params: { _t: Date.now() },
      })
        .then(res => {
          if (!isCurrent) return;

          const list: FormFieldType[] = res.data || [];
          const ordered: FormFieldType[] = [];
          const roots = list.filter(f => !f.parent_field_id);
          const childMap = new Map<number, FormFieldType[]>();
          list.forEach(f => {
            if (f.parent_field_id) {
              const pid = Number(f.parent_field_id);

              if (!childMap.has(pid)) childMap.set(pid, []);

              childMap.get(pid)!.push(f);
            }
          });

          const append = (item: FormFieldType) => {
            ordered.push(item);
            (childMap.get(Number(item.id)) ?? []).forEach(append);
          };

          roots.forEach(append);
          const added = new Set(ordered.map(f => Number(f.id)));
          list.forEach(f => { if (!added.has(Number(f.id))) ordered.push(f); });

          setFormFields(ordered);
          setData('form_data', {});
          setData('attachments', {});
        })
        .catch(() => {
          if (!isCurrent) return;

          setFormFields([]);
          setFieldsError(true);
        })
        .finally(() => {
          if (isCurrent) setFieldsLoading(false);
        });
    } else {
      setFormFields([]);
      setFieldsLoading(false);
    }

    return () => {
      isCurrent = false;
    };
  }, [data.sub_unit_id, fieldsReloadKey]);

  useEffect(() => {
    if (activeStep === STEPS.length - 1) {
      setCanSubmit(false);
      const timer = setTimeout(() => setCanSubmit(true), 1000);

      return () => clearTimeout(timer);
    }
  }, [activeStep]);

  const uploadFields = formFields.filter(f => f.tipe_field === 'upload_gambar' || f.tipe_field === 'upload_file');
  const nonUploadFields = formFields.filter(f => f.tipe_field !== 'upload_gambar' && f.tipe_field !== 'upload_file');

  const handleFieldChange = (fieldId: number, value: any) => {
    setData(data => ({
      ...data,
      form_data: {
        ...data.form_data,
        [fieldId]: value
      }
    }));
  };

  const handleFileChange = (fieldId: number, files: FileList | null) => {
    const currentFiles = data.attachments[String(fieldId)] || [];
    const newAttachments = { ...data.attachments };
    
    if (files && files.length > 0) {
      const incomingFiles = Array.from(files);
      
      if (currentFiles.length + incomingFiles.length > 3) {
        Swal.fire({
          icon: 'error',
          title: 'Batas Lampiran',
          text: 'Maksimal hanya 3 lampiran per isian.',
          confirmButtonColor: '#3b82f6'
        });

        return;
      }

      const isImageField = uploadFields.find(f => f.id === fieldId)?.tipe_field === 'upload_gambar';
      const allowedExtensions = isImageField ? TICKET_IMAGE_EXTENSIONS : TICKET_ATTACHMENT_EXTENSIONS;

      const validFiles = incomingFiles.filter(file => {
        const extension = file.name.split('.').pop()?.toLowerCase() ?? '';

        if (!allowedExtensions.has(extension)) {
          Swal.fire({
            icon: 'error',
            title: 'Format File Tidak Didukung',
            text: ['heic', 'heif'].includes(extension)
              ? `${file.name} berformat HEIC (foto iPhone). Ubah dulu ke JPG atau unggah tangkapan layarnya.`
              : `Format ${file.name} tidak didukung. Gunakan ${isImageField ? 'JPG, PNG, atau WEBP' : 'gambar, PDF, dokumen Office, CSV, atau ZIP'}.`,
            confirmButtonColor: '#3b82f6'
          });

          return false;
        }

        if (file.size > 3 * 1024 * 1024) {
          Swal.fire({
            icon: 'error',
            title: 'File Terlalu Besar',
            text: `Ukuran file ${file.name} melebihi 3 MB.`,
            confirmButtonColor: '#3b82f6'
          });

          return false;
        }

        return true;
      });
      
      newAttachments[String(fieldId)] = [...currentFiles, ...validFiles];
    }

    setData('attachments', newAttachments);
  };

  const removeFile = (fieldId: number, indexToRemove: number) => {
    const currentFiles = data.attachments[String(fieldId)] || [];
    const newAttachments = { ...data.attachments };
    newAttachments[String(fieldId)] = currentFiles.filter((_, i) => i !== indexToRemove);
    setData('attachments', newAttachments);
  };

  const isFieldVisible = (field: FormFieldType) => {
    if (!field.parent_field_id) return true;

    const parentVal = data.form_data[String(field.parent_field_id)];

    if (parentVal === undefined || parentVal === null) return false;

    const trigger = normalizeOption(field.trigger_value);

    if (Array.isArray(parentVal)) {
      return parentVal.some(v => normalizeOption(v) === trigger);
    }

    return normalizeOption(parentVal) === trigger;
  };

  const validateStep = (step: number) => {
    clearErrors();
    let isValid = true;

    if (step === 0) {
      if (!data.unit_id) { setError('unit_id', 'Kanal Layanan wajib dipilih'); isValid = false; }

      if (!data.sub_unit_id) { setError('sub_unit_id', 'Jenis Layanan wajib dipilih'); isValid = false; }
    } else if (step === 1) {
      nonUploadFields.forEach(field => {
        const isVisible = isFieldVisible(field);

        if (!isVisible || field.tipe_field === 'info_peraturan') {
          return;
        }

        const val = data.form_data[field.id];
        // Angka 0 adalah jawaban sah; array kosong menjadi string kosong.
        const isEmpty = val === false || String(val ?? '').trim() === '';

        if (field.wajib && isEmpty) {
          setError(`form_data.${field.id}`, `${field.label} wajib diisi`);
          isValid = false;

          return;
        }

        if (!isEmpty && field.tipe_field === 'tanggal') {
          const dateError = validateDateFieldValue(field, val);

          if (dateError) {
            setError(`form_data.${field.id}`, dateError);
            isValid = false;
          }
        }
      });
    } else if (step === 2) {
      uploadFields.forEach(field => {
        const isVisible = isFieldVisible(field);

        if (isVisible && field.wajib) {
          const files = data.attachments[String(field.id)];

          if (!files || files.length === 0) {
            setError(`attachments.${field.id}`, `${field.label} wajib diunggah`);
            isValid = false;
          }
        }
      });
    }

    return isValid;
  };

  const nextStep = () => {
    if (fieldsLoading || (activeStep > 0 && fieldsError)) return;

    if (validateStep(activeStep)) {
      setDirection(1);
      setActiveStep(prev => Math.min(prev + 1, STEPS.length - 1));
    } else {
      const hasDateError = activeStep === 1 && nonUploadFields.some(field => {
        if (!isFieldVisible(field) || field.tipe_field !== 'tanggal') return false;

        const val = data.form_data[field.id];

        return val !== undefined && val !== null && val !== '' && validateDateFieldValue(field, val) !== null;
      });

      Swal.fire({
        icon: 'error',
        title: hasDateError ? 'Tanggal Tidak Valid' : 'Data Belum Lengkap',
        text: hasDateError
          ? 'Periksa kembali pilihan tanggal agar sesuai batas aturan layanan.'
          : 'Harap lengkapi semua isian yang wajib sebelum melanjutkan.',
        confirmButtonColor: '#3b82f6'
      });
    }
  };
  
  const prevStep = () => {
    clearErrors();
    setDirection(-1);
    setActiveStep(prev => Math.max(prev - 1, 0));
  };

  const handleSubmit = (e: React.FormEvent) => {
    e.preventDefault();

    if (activeStep !== STEPS.length - 1) return;
    transform((data) => ({
      ...data,
      form_data: JSON.stringify(data.form_data),
    }));
    // Koneksi bisa putus setelah server menyimpan tiket, jadi arahkan cek Riwayat dulu agar tidak dobel.
    post(route('tiket.store'), {
      onNetworkError: () => {
        Swal.fire({
          icon: 'error',
          title: 'Koneksi Bermasalah',
          text: 'Server tidak merespons. Periksa internet dan cek Riwayat Tiket di tab baru. Jika tiket belum ada, tekan Kirim Tiket lagi. Bila tetap gagal, pilih ulang lampirannya.',
          confirmButtonColor: '#3b82f6'
        });

        return false;
      },
      onHttpException: (response) => {
        // 419 dan 429 sudah ditangani secara global di app.tsx.
        if (response.status === 419 || response.status === 429) return;

        Swal.fire({
          icon: 'error',
          title: 'Tiket Gagal Dikirim',
          text: `Server mengalami kendala (kode ${response.status}). Cek Riwayat Tiket di tab baru sebelum mengirim ulang. Jika masih gagal, kirim kode ini ke admin.`,
          confirmButtonColor: '#3b82f6'
        });

        return false;
      },
    });
  };

  function ReviewSection({ title, icon, children }: { title: string; icon?: React.ReactNode; children: React.ReactNode }) {
    return (
      <Card className="border-green-200 shadow-sm">
        <CardHeader className="py-3 bg-green-50/50">
          <CardTitle className="text-sm flex items-center gap-2">
            {icon}
            {title}
          </CardTitle>
        </CardHeader>
        <CardContent className="py-3 space-y-1.5 text-sm">
          {children}
        </CardContent>
      </Card>
    );
  }

  function ReviewRow({ label, value }: { label: string; value: React.ReactNode }) {
    return (
      <div className="flex justify-between items-center py-0.5 border-b border-dashed border-slate-100 last:border-0">
        <span className="text-slate-500">{label}</span>
        <span className="font-medium text-right max-w-[60%] truncate">{value}</span>
      </div>
    );
  }

  const getSelectedName = (list: any[], id: string | number) => {
    const item = list.find((i: any) => String(i.id) === String(id));

    return item ? (item.nama_unit || item.nama_layanan || '-') : '-';
  };

  const renderFilePreview = (fieldId: number, field: FormFieldType) => {
    const files = data.attachments[String(fieldId)] || [];
    const attachmentError = getFirstFieldError(errors, `attachments.${fieldId}`);
    const isImage = field.tipe_field === 'upload_gambar';
    const acceptedFormatText = isImage ? 'Format: JPG, JPEG, PNG, WEBP.' : 'Format: JPG, PNG, WEBP, PDF, Word, Excel, PowerPoint, CSV, ZIP.';
    const acceptFormats = isImage ? '.jpg,.jpeg,.png,.webp' : TICKET_ATTACHMENT_ACCEPT;

    return (
      <div className="mt-1 space-y-3">
        <FileDropzone
          accept={acceptFormats}
          multiple={true}
          onFilesSelected={(files) => handleFileChange(fieldId, files)}
          description={`Dapat mengunggah hingga 3 file (maks. 3MB per file). ${acceptedFormatText}`}
        />
        
        {attachmentError && (
          <p className="text-red-500 text-xs">{attachmentError}</p>
        )}

        {files.length > 0 && (
          <div className="space-y-2">
            {files.map((file, idx) => (
              <motion.div
                key={idx}
                initial={{ opacity: 0, y: 10 }}
                animate={{ opacity: 1, y: 0 }}
                exit={{ opacity: 0, scale: 0.9 }}
                className="flex items-center gap-3 p-3 bg-gray-50 rounded-lg border"
              >
                {isImage ? (
                  <img src={URL.createObjectURL(file)} alt={file.name} className="w-16 h-16 object-cover rounded shadow-sm" />
                ) : (
                  <FileText className="w-10 h-10 text-gray-400" />
                )}
                <div className="flex-1 min-w-0">
                  <p className="text-sm font-medium truncate">{file.name}</p>
                  <p className="text-xs text-gray-500">{(file.size / 1024).toFixed(1)} KB</p>
                </div>
                <Button type="button" variant="ghost" size="icon" onClick={() => removeFile(fieldId, idx)}>
                  <Trash2 className="w-4 h-4 text-red-500" />
                </Button>
              </motion.div>
            ))}
          </div>
        )}
      </div>
    );
  };

  return (
    <UserLayout title="Buat Tiket Baru">
      <div className="max-w-4xl mx-auto py-8 px-4">
        <Head title="Buat Tiket Baru" />
        <div className="flex flex-wrap items-center justify-between gap-3 mb-6">
          <h1 className="text-2xl font-bold">Buat Tiket Baru</h1>
          <Link href={route('tiket.bulk.create')}>
            <Button type="button" variant="outline" size="sm" className="gap-1.5">
              <Layers className="h-4 w-4" />
              Ajukan Banyak Tiket
            </Button>
          </Link>
        </div>

        <Stepper steps={STEPS} activeStep={activeStep} className="mb-8" />

        <Card className="overflow-hidden border-slate-200/80 shadow-sm">
          <CardHeader className="bg-slate-50/50 border-b">
            <CardTitle>{STEPS[activeStep].label}</CardTitle>
            <CardDescription>{STEPS[activeStep].description}</CardDescription>
          </CardHeader>
          <CardContent className="pt-6">
            <form onSubmit={handleSubmit}>
              <AnimatePresence mode="wait" custom={direction}>
                <motion.div
                  key={activeStep}
                  custom={direction}
                  variants={stepVariants}
                  initial="enter"
                  animate="center"
                  exit="exit"
                  transition={{ type: "spring", stiffness: 350, damping: 30 }}
                >
                  {activeStep === 0 && (
                    <div className="space-y-6">
                      <div>
                        <Label className="mb-3 block text-base font-semibold">Kanal Layanan <span className="text-red-500">*</span></Label>
                        <RadioCardGrid
                          gridId="kanalGrid"
                          options={unitList}
                          value={data.unit_id}
                          onChange={(val: string) => {
                            setData(prev => ({ ...prev, unit_id: val, sub_unit_id: '' }));
                            subUnits.load(val);
                          }}
                          labelKey="nama_unit"
                          showIcon={true}
                        />
                        {errors.unit_id && <p className="text-red-500 text-sm mt-1">{errors.unit_id}</p>}
                      </div>
                      <div>
                        <Label className="mb-3 block text-base font-semibold">Jenis Layanan <span className="text-red-500">*</span></Label>
                        {subUnits.loading ? (
                          <p className="text-sm text-gray-500 italic">Memuat...</p>
                        ) : (
                          <RadioCardGrid
                            gridId="jenisGrid"
                            options={subUnits.options}
                            value={data.sub_unit_id}
                            onChange={(val: string) => setData('sub_unit_id', val)}
                            labelKey="nama_layanan"
                            disabled={!data.unit_id}
                          />
                        )}
                        {errors.sub_unit_id && <p className="text-red-500 text-sm mt-1">{errors.sub_unit_id}</p>}
                      </div>
                    </div>
                  )}

                  {activeStep === 1 && (
                    <div>
                      {fieldsLoading ? (
                        <p className="text-sm text-slate-500">Memuat form...</p>
                      ) : !data.sub_unit_id ? (
                        <p className="text-sm text-slate-500">Silakan pilih layanan terlebih dahulu.</p>
                      ) : fieldsError ? (
                        <div role="alert" className="space-y-3 p-3 bg-red-50 border border-red-200 rounded-lg text-sm text-red-700">
                          <p>Formulir gagal dimuat. Periksa koneksi internet lalu coba lagi.</p>
                          <Button type="button" variant="outline" size="sm" onClick={() => setFieldsReloadKey(key => key + 1)}>
                            Coba Lagi
                          </Button>
                        </div>
                      ) : nonUploadFields.length === 0 ? (
                        <p className="text-sm text-slate-500">Tidak ada field form untuk layanan ini.</p>
                      ) : (
                        <DynamicField
                          fields={nonUploadFields}
                          values={data.form_data}
                          onChange={handleFieldChange}
                          errors={errors}
                        />
                      )}
                    </div>
                  )}

                  {activeStep === 2 && (
                    <div>
                      {fieldsLoading ? (
                        <p className="text-sm text-slate-500">Memuat...</p>
                      ) : uploadFields.length === 0 ? (
                        <p className="text-sm text-slate-500 mt-2">Tidak ada lampiran yang diperlukan untuk layanan ini.</p>
                      ) : (
                        <div className="space-y-6">
                          {uploadFields
                            .filter(isFieldVisible)
                            .map(field => (
                              <div key={field.id}>
                                <div className="flex items-center gap-2">
                                  <Label className="text-sm font-medium">{field.label}</Label>
                                  {field.wajib ? (
                                    <span className="text-xs bg-red-100 text-red-600 px-2 py-0.5 rounded">Wajib</span>
                                  ) : (
                                    <span className="text-xs bg-gray-100 text-gray-500 px-2 py-0.5 rounded">Opsional</span>
                                  )}
                                </div>
                                {renderFilePreview(field.id, field)}
                              </div>
                            ))}
                        </div>
                      )}
                    </div>
                  )}

                  {activeStep === 3 && (
                    <div className="space-y-4">
                      <ReviewSection title="Pilihan Layanan" icon={<CheckCircle2 className="w-4 h-4 text-green-500" />}>
                        <ReviewRow label="Kanal Layanan" value={getSelectedName(unitList, data.unit_id)} />
                        <ReviewRow label="Jenis Layanan" value={subUnits.options.find((s: any) => String(s.id) === String(data.sub_unit_id))?.nama_layanan || '-'} />
                      </ReviewSection>

                      {nonUploadFields.length > 0 && (
                        <ReviewSection title="Isian Form" icon={<CheckCircle2 className="w-4 h-4 text-green-500" />}>
                          {nonUploadFields
                            .filter(isFieldVisible)
                            .map(field => {
                              const value = data.form_data[field.id];
                              let displayValue: React.ReactNode = '-';

                              if (field.tipe_field === 'checkbox') {
                                displayValue = value ? 'Ya' : 'Tidak';
                              } else if (field.tipe_field === 'multi_pilih' && Array.isArray(value)) {
                                displayValue = value.length ? value.join(', ') : '-';
                              } else if (field.tipe_field === 'nominal_rp' && value) {
                                displayValue = new Intl.NumberFormat('id-ID', { style: 'currency', currency: 'IDR', maximumFractionDigits: 0 }).format(Number(value));
                              } else if (value != null && !Array.isArray(value)) {
                                displayValue = String(value);
                              }

                              return <ReviewRow key={field.id} label={field.label} value={displayValue} />;
                            })}
                        </ReviewSection>
                      )}

                      {(uploadFields.length > 0) && (
                        <ReviewSection title="Lampiran" icon={<CheckCircle2 className="w-4 h-4 text-green-500" />}>
                          {uploadFields
                            .filter(isFieldVisible)
                            .map(field => {
                              const files = data.attachments[String(field.id)] || [];

                              return (
                                <ReviewRow 
                                  key={field.id} 
                                  label={field.label} 
                                  value={files.length > 0 
                                    ? files.map(f => f.name).join(', ') 
                                    : <span className="text-red-400">Belum diunggah</span>} 
                                />
                              );
                            })}
                        </ReviewSection>
                      )}

                      {Object.keys(errors).length > 0 && (
                        <div className="flex items-start gap-2 p-3 bg-red-50 border border-red-200 rounded-lg text-sm text-red-700">
                          <AlertCircle className="w-5 h-5 flex-shrink-0 mt-0.5" />
                          <div>
                            <p className="font-medium">Terdapat kesalahan:</p>
                            <ul className="list-disc list-inside mt-1">
                              {Object.entries(errors).map(([key, msg]) => (
                                <li key={key}>{String(msg)}</li>
                              ))}
                            </ul>
                          </div>
                        </div>
                      )}

                      <p className="text-xs text-slate-400 flex items-center gap-1">
                        <Info className="w-3 h-3" />
                        Pastikan semua data sudah benar sebelum mengirim tiket.
                      </p>
                    </div>
                  )}
                </motion.div>
              </AnimatePresence>

              {/* Action Buttons */}
              <div className="mt-8 flex justify-between pt-4 border-t">
                <motion.div whileTap={{ scale: 0.95 }}>
                  <Button type="button" variant="outline" onClick={prevStep} disabled={activeStep === 0}>
                    Kembali
                  </Button>
                </motion.div>

                {activeStep < STEPS.length - 1 ? (
                  <motion.div whileTap={{ scale: 0.95 }}>
                    <Button type="button" onClick={nextStep} disabled={fieldsLoading || (activeStep > 0 && fieldsError)}>
                      {fieldsLoading ? "Memuat..." : "Lanjut"}
                    </Button>
                  </motion.div>
                ) : (
                  <motion.div whileTap={{ scale: 0.95 }}>
                    <Button type="submit" disabled={processing || !canSubmit}>
                      {processing ? "Mengirim..." : !canSubmit ? "Mohon Tunggu..." : "Kirim Tiket"}
                    </Button>
                  </motion.div>
                )}
              </div>
            </form>
          </CardContent>
        </Card>
      </div>
    </UserLayout>
  );
}
