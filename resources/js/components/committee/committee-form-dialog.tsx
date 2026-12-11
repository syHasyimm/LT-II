import { Form } from '@inertiajs/react';
import type { ReactNode } from 'react';
import { useState } from 'react';
import { Field } from '@/components/form/field';
import { PhotoUpload } from '@/components/gudep/photo-upload';
import { Button } from '@/components/ui/button';
import {
    Dialog,
    DialogContent,
    DialogDescription,
    DialogTitle,
    DialogTrigger,
} from '@/components/ui/dialog';
import { Input } from '@/components/ui/input';
import { Segmented } from '@/components/ui/segmented';
import { Spinner } from '@/components/ui/spinner';
import { store, update } from '@/routes/admin/committee';

export type CommitteeMemberRow = {
    id: number;
    name: string;
    position: string;
    gender: 'L' | 'P';
    gender_label: string;
    serial_number: string;
    has_photo: boolean;
    photo_url: string | null;
};

/**
 * Tambah atau ubah data panitia. Foto opsional: tanpa foto, kartu memakai
 * gambar pembina putra/putri sesuai jenis kelamin.
 */
export function CommitteeFormDialog({
    member,
    maxUploadMb,
    trigger,
}: {
    member?: CommitteeMemberRow;
    maxUploadMb: number;
    trigger: ReactNode;
}) {
    const [open, setOpen] = useState(false);
    const editing = member !== undefined;
    const prefix = editing ? `committee-${member.id}` : 'committee-new';

    return (
        <Dialog open={open} onOpenChange={setOpen}>
            <DialogTrigger asChild>{trigger}</DialogTrigger>
            <DialogContent className="max-h-[90dvh] overflow-y-auto rounded-3xl border-line bg-ivory sm:max-w-md">
                <DialogTitle className="font-display text-2xl text-ink">
                    {editing ? 'Ubah panitia' : 'Tambah panitia'}
                </DialogTitle>
                <DialogDescription className="text-sm text-ink-muted">
                    {editing
                        ? `Nomor seri ${member.serial_number} tetap sama.`
                        : 'Nomor seri diberikan otomatis saat disimpan.'}
                </DialogDescription>
                <Form
                    {...(editing ? update.form(member.id) : store.form())}
                    options={{ preserveScroll: true }}
                    resetOnSuccess={!editing}
                    onSuccess={() => setOpen(false)}
                    className="grid gap-4"
                >
                    {({ processing, errors }) => (
                        <>
                            <Field
                                id={`${prefix}-name`}
                                label="Nama"
                                error={errors.name}
                            >
                                <Input
                                    id={`${prefix}-name`}
                                    name="name"
                                    defaultValue={member?.name}
                                    maxLength={120}
                                    placeholder="Contoh: Budi Santoso"
                                    required
                                />
                            </Field>
                            <Field
                                id={`${prefix}-position`}
                                label="Jabatan"
                                error={errors.position}
                                hint="Tercetak di pita ID Card."
                            >
                                <Input
                                    id={`${prefix}-position`}
                                    name="position"
                                    defaultValue={member?.position}
                                    maxLength={60}
                                    placeholder="Contoh: Seksi Acara"
                                    required
                                />
                            </Field>
                            <div className="grid gap-2">
                                <span className="text-sm font-semibold text-ink">
                                    Jenis kelamin
                                </span>
                                <Segmented
                                    name="gender"
                                    defaultValue={member?.gender ?? 'L'}
                                    options={[
                                        { value: 'L', label: 'Laki-laki' },
                                        { value: 'P', label: 'Perempuan' },
                                    ]}
                                />
                                {errors.gender && (
                                    <p
                                        role="alert"
                                        className="text-sm font-medium text-maroon-600"
                                    >
                                        {errors.gender}
                                    </p>
                                )}
                            </div>
                            <PhotoUpload
                                variant="bar"
                                hint="Opsional"
                                currentUrl={member?.photo_url}
                                maxUploadMb={maxUploadMb}
                                error={errors.photo}
                            />
                            <p className="-mt-2 text-xs text-ink-soft">
                                Tanpa foto, kartu memakai gambar pembina
                                putra/putri.
                            </p>
                            <Button
                                type="submit"
                                size="xl"
                                disabled={processing}
                            >
                                {processing && <Spinner />}
                                {editing
                                    ? 'Simpan perubahan'
                                    : 'Tambah panitia'}
                            </Button>
                        </>
                    )}
                </Form>
            </DialogContent>
        </Dialog>
    );
}
