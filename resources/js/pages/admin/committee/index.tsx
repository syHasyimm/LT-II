import { Head, Link, router } from '@inertiajs/react';
import {
    LayoutGrid,
    Pencil,
    Plus,
    Printer,
    Search,
    Trash2,
    TriangleAlert,
    UserRound,
    X,
} from 'lucide-react';
import { useState } from 'react';
import type { CommitteeMemberRow } from '@/components/committee/committee-form-dialog';
import { CommitteeFormDialog } from '@/components/committee/committee-form-dialog';
import { ImportCommittee } from '@/components/committee/import-committee';
import { ConfirmDialog } from '@/components/confirm-dialog';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { AdminPageHeader } from '@/layouts/admin-layout';
import { cn } from '@/lib/utils';
import { destroy, index, print } from '@/routes/admin/committee';

type Props = {
    members: CommitteeMemberRow[];
    total: number;
    search: string;
    template: { name: string } | null;
    maxUploadMb: number;
    printLimit: number;
    importMaxRows: number;
};

type PrintMode = 'single' | 'sheet';

/** Data panitia perkemahan dan cetak ID Card panitia (latar merah). */
export default function CommitteeIndex({
    members,
    total,
    search,
    template,
    maxUploadMb,
    printLimit,
    importMaxRows,
}: Props) {
    const [selected, setSelected] = useState<number[]>([]);
    const [query, setQuery] = useState(search);

    const visibleIds = members.map((member) => member.id);
    const chosen = selected.filter((id) => visibleIds.includes(id));
    const allChecked =
        members.length > 0 && chosen.length === visibleIds.length;
    const tooManySelected = chosen.length > printLimit;
    const tooManyAll = total > printLimit;

    const toggle = (id: number) =>
        setSelected((current) =>
            current.includes(id)
                ? current.filter((value) => value !== id)
                : [...current, id],
        );

    const runSearch = (value: string) =>
        router.get(
            index.url(),
            value.trim() === '' ? {} : { q: value.trim() },
            { preserveState: true, preserveScroll: true, replace: true },
        );

    const printUrl = (mode: PrintMode, ids?: number[]) =>
        print.url({ query: ids ? { mode, ids } : { mode } });

    return (
        <>
            <Head title="Panitia" />
            <AdminPageHeader
                title="Panitia"
                description="Data panitia perkemahan dan ID Card panitia berlatar merah. Ukuran 80 × 124 mm, cetak satuan atau lembar A4 berisi 4 kartu."
                actions={
                    <div className="flex flex-wrap gap-3">
                        <ImportCommittee maxRows={importMaxRows} />
                        <CommitteeFormDialog
                            maxUploadMb={maxUploadMb}
                            trigger={
                                <Button size="xl">
                                    <Plus className="size-4" /> Tambah panitia
                                </Button>
                            }
                        />
                    </div>
                }
            />

            {template ? (
                <p className="mb-5 flex flex-wrap items-center gap-2 rounded-2xl border border-line bg-white px-5 py-3 text-sm text-ink-muted">
                    Template aktif:
                    <span className="font-semibold text-ink">
                        {template.name}
                    </span>
                    <Link
                        href="/admin/template"
                        className="ml-auto font-bold text-maroon-700 hover:underline"
                    >
                        Atur template
                    </Link>
                </p>
            ) : (
                <p
                    role="alert"
                    className="mb-5 flex flex-wrap items-center gap-2 rounded-2xl border border-maroon-600/30 bg-maroon-100/40 px-5 py-3 text-sm font-medium text-maroon-700"
                >
                    <TriangleAlert className="size-4 shrink-0" aria-hidden />
                    Template ID Card Panitia belum aktif. Kartu belum bisa
                    dicetak.
                    <Link
                        href="/admin/template"
                        className="ml-auto font-bold underline-offset-4 hover:underline"
                    >
                        Buka halaman Template
                    </Link>
                </p>
            )}

            <div className="rounded-3xl border border-line bg-white">
                <div className="flex flex-wrap items-center gap-3 border-b border-line p-4">
                    <form
                        role="search"
                        className="relative min-w-[220px] flex-1"
                        onSubmit={(event) => {
                            event.preventDefault();
                            runSearch(query);
                        }}
                    >
                        <Search
                            className="pointer-events-none absolute top-1/2 left-3.5 size-4 -translate-y-1/2 text-ink-soft"
                            aria-hidden
                        />
                        <Input
                            type="search"
                            aria-label="Cari nama atau jabatan"
                            placeholder="Cari nama atau jabatan…"
                            value={query}
                            onChange={(event) => setQuery(event.target.value)}
                            className="h-11 rounded-xl pl-10"
                        />
                        {search !== '' && (
                            <button
                                type="button"
                                aria-label="Hapus pencarian"
                                onClick={() => {
                                    setQuery('');
                                    runSearch('');
                                }}
                                className="absolute top-1/2 right-3 -translate-y-1/2 text-ink-soft hover:text-ink"
                            >
                                <X className="size-4" />
                            </button>
                        )}
                    </form>

                    {chosen.length > 0 ? (
                        <PrintButtons
                            label={`Cetak ${chosen.length} terpilih`}
                            disabled={tooManySelected || !template}
                            href={(mode) => printUrl(mode, chosen)}
                        />
                    ) : (
                        <PrintButtons
                            label={`Cetak semua (${total})`}
                            disabled={total === 0 || tooManyAll || !template}
                            href={(mode) => printUrl(mode)}
                        />
                    )}
                </div>

                {(tooManySelected || (chosen.length === 0 && tooManyAll)) && (
                    <p
                        role="alert"
                        className="flex items-center gap-2 border-b border-line bg-gold-100/60 px-5 py-2.5 text-sm text-gold-800"
                    >
                        <TriangleAlert
                            className="size-4 shrink-0"
                            aria-hidden
                        />
                        Maksimal {printLimit} kartu sekali cetak. Pilih panitia
                        yang akan dicetak.
                    </p>
                )}

                {members.length === 0 ? (
                    <div className="grid justify-items-center gap-2 px-6 py-14 text-center">
                        <UserRound
                            className="size-10 text-ink-soft"
                            strokeWidth={1.4}
                            aria-hidden
                        />
                        <p className="font-semibold text-ink">
                            {search !== ''
                                ? `Tidak ada panitia yang cocok dengan “${search}”.`
                                : 'Belum ada panitia.'}
                        </p>
                        {search === '' && (
                            <p className="max-w-sm text-sm text-ink-muted">
                                Tambahkan satu per satu atau impor dari Excel
                                berisi Nama, Jabatan, dan Jenis Kelamin.
                            </p>
                        )}
                    </div>
                ) : (
                    <div className="overflow-x-auto">
                        <table className="w-full min-w-[760px] text-left text-sm">
                            <thead className="text-xs font-bold tracking-wide text-ink-soft uppercase">
                                <tr className="border-b border-line">
                                    <th className="w-12 px-4 py-3">
                                        <input
                                            type="checkbox"
                                            aria-label="Pilih semua panitia"
                                            checked={allChecked}
                                            onChange={() =>
                                                setSelected(
                                                    allChecked
                                                        ? []
                                                        : visibleIds,
                                                )
                                            }
                                            className="size-4 accent-maroon-700"
                                        />
                                    </th>
                                    <th className="px-2 py-3">Panitia</th>
                                    <th className="px-2 py-3">Jabatan</th>
                                    <th className="px-2 py-3">Jenis kelamin</th>
                                    <th className="px-2 py-3">Nomor seri</th>
                                    <th className="px-4 py-3 text-right">
                                        Aksi
                                    </th>
                                </tr>
                            </thead>
                            <tbody className="divide-y divide-line">
                                {members.map((member) => (
                                    <tr
                                        key={member.id}
                                        className={cn(
                                            chosen.includes(member.id) &&
                                                'bg-gold-100/40',
                                        )}
                                    >
                                        <td className="px-4 py-3">
                                            <input
                                                type="checkbox"
                                                aria-label={`Pilih ${member.name}`}
                                                checked={chosen.includes(
                                                    member.id,
                                                )}
                                                onChange={() =>
                                                    toggle(member.id)
                                                }
                                                className="size-4 accent-maroon-700"
                                            />
                                        </td>
                                        <td className="px-2 py-3">
                                            <div className="flex items-center gap-3">
                                                <Photo member={member} />
                                                <span className="font-semibold text-ink">
                                                    {member.name}
                                                </span>
                                            </div>
                                        </td>
                                        <td className="px-2 py-3 text-ink">
                                            {member.position}
                                        </td>
                                        <td className="px-2 py-3 text-ink-muted">
                                            {member.gender_label}
                                        </td>
                                        <td className="px-2 py-3 font-mono text-xs text-ink-muted">
                                            {member.serial_number}
                                        </td>
                                        <td className="px-4 py-3">
                                            <div className="flex justify-end gap-1">
                                                <Button
                                                    asChild
                                                    size="sm"
                                                    variant="ghost"
                                                    className="rounded-lg"
                                                >
                                                    <a
                                                        href={printUrl(
                                                            'single',
                                                            [member.id],
                                                        )}
                                                        target="_blank"
                                                        rel="noreferrer"
                                                        aria-disabled={
                                                            !template
                                                        }
                                                    >
                                                        <Printer className="size-3.5" />{' '}
                                                        Cetak
                                                    </a>
                                                </Button>
                                                <CommitteeFormDialog
                                                    member={member}
                                                    maxUploadMb={maxUploadMb}
                                                    trigger={
                                                        <Button
                                                            size="sm"
                                                            variant="ghost"
                                                            className="rounded-lg"
                                                        >
                                                            <Pencil className="size-3.5" />{' '}
                                                            Ubah
                                                        </Button>
                                                    }
                                                />
                                                <ConfirmDialog
                                                    trigger={
                                                        <Button
                                                            size="sm"
                                                            variant="ghost"
                                                            className="rounded-lg text-maroon-600"
                                                        >
                                                            <Trash2 className="size-3.5" />{' '}
                                                            Hapus
                                                        </Button>
                                                    }
                                                    title="Hapus panitia?"
                                                    description={`${member.name} beserta fotonya akan dihapus. Kartu dengan nomor seri ${member.serial_number} tidak lagi sah saat diverifikasi.`}
                                                    confirmLabel="Hapus"
                                                    onConfirm={() => {
                                                        setSelected((current) =>
                                                            current.filter(
                                                                (id) =>
                                                                    id !==
                                                                    member.id,
                                                            ),
                                                        );
                                                        router.delete(
                                                            destroy.url(
                                                                member.id,
                                                            ),
                                                            {
                                                                preserveScroll: true,
                                                            },
                                                        );
                                                    }}
                                                />
                                            </div>
                                        </td>
                                    </tr>
                                ))}
                            </tbody>
                        </table>
                    </div>
                )}
            </div>
        </>
    );
}

function Photo({ member }: { member: CommitteeMemberRow }) {
    if (member.photo_url) {
        return (
            <img
                src={member.photo_url}
                alt=""
                className="size-10 shrink-0 rounded-full object-cover"
            />
        );
    }

    return (
        <span
            title="Tanpa foto: kartu memakai gambar pembina"
            className="grid size-10 shrink-0 place-items-center rounded-full bg-sand text-[10px] font-bold text-ink-muted"
        >
            Vektor
        </span>
    );
}

function PrintButtons({
    label,
    disabled,
    href,
}: {
    label: string;
    disabled: boolean;
    href: (mode: PrintMode) => string;
}) {
    const modes: { mode: PrintMode; text: string; icon: typeof Printer }[] = [
        { mode: 'single', text: 'Satuan', icon: Printer },
        { mode: 'sheet', text: 'Lembar A4', icon: LayoutGrid },
    ];

    return (
        <div className="flex flex-wrap items-center gap-2">
            <span className="text-sm font-semibold text-ink">{label}</span>
            {modes.map(({ mode, text, icon: Icon }) =>
                disabled ? (
                    <Button
                        key={mode}
                        variant="outline"
                        className="h-11 rounded-xl"
                        disabled
                    >
                        <Icon className="size-4" /> {text}
                    </Button>
                ) : (
                    <Button
                        key={mode}
                        asChild
                        variant="outline"
                        className="h-11 rounded-xl"
                    >
                        <a href={href(mode)} target="_blank" rel="noreferrer">
                            <Icon className="size-4" /> {text}
                        </a>
                    </Button>
                ),
            )}
        </div>
    );
}
