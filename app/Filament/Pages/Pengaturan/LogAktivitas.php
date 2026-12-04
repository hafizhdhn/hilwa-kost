<?php

namespace App\Filament\Pages\Pengaturan;

use App\Filament\Support\FilterPeriode;
use App\Models\User;
use App\Support\Format;
use Filament\Actions\Action;
use Filament\Pages\Page;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Concerns\InteractsWithTable;
use Filament\Tables\Contracts\HasTable;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Livewire\Attributes\Url;
use Spatie\Activitylog\Models\Activity;

/** P30 Jejak audit (FR-52): baca saja, data sensitif sudah disamarkan saat dicatat. */
class LogAktivitas extends Page implements HasTable
{
    use HalamanPengaturan, InteractsWithTable;

    protected string $view = 'filament.pengaturan.audit';

    protected static ?string $slug = 'audit';

    protected static bool $shouldRegisterNavigation = false;

    #[Url(as: 'filters')]
    public ?array $tableFilters = null;

    public const JENIS = [
        'login' => 'Login dan keamanan',
        'tambah' => 'Tambah data',
        'ubah' => 'Ubah data',
        'hapus' => 'Hapus atau arsip',
        'dokumen' => 'Akses dokumen',
        'unduh' => 'Export dan unduhan',
        'pengaturan' => 'Pengaturan dan akun',
        'privasi' => 'Privasi',
    ];

    public const OBJEK = [
        'user' => 'Akun', 'occupancy' => 'Hunian', 'tenant_document' => 'Dokumen', 'reminder_log' => 'Pengingat',
        'property' => 'Properti', 'unit' => 'Kamar', 'tenant' => 'Penghuni', 'lease' => 'Sewa', 'bill' => 'Tagihan',
        'payment' => 'Pembayaran', 'income' => 'Pemasukan', 'expense' => 'Pengeluaran', 'category' => 'Kategori',
        'document_type' => 'Jenis dokumen',
    ];

    /** Kolom yang tidak ditampilkan di detail perubahan. */
    private const ABAIKAN = ['ip', 'perangkat', 'updated_at', 'created_at'];

    public function menuPengaturan(): string
    {
        return 'audit';
    }

    public function getSubheading(): ?string
    {
        return 'Catatan semua aktivitas, hanya bisa dibaca. Data sensitif disamarkan.';
    }

    /** @return array{0: string, 1: string} label dan warna */
    public static function aksi(Activity $a): array
    {
        return match (true) {
            $a->log_name === 'keamanan' && $a->description === 'Masuk' => ['Login', 'gray'],
            $a->log_name === 'keamanan' => ['Keamanan', 'danger'],
            $a->event === 'created' => ['Tambah data', 'success'],
            $a->event === 'updated' => ['Ubah data', 'info'],
            $a->event === 'deleted' => [in_array($a->subject_type, ['income', 'expense'], true) ? 'Arsipkan' : 'Hapus data', 'danger'],
            $a->event === 'restored' => ['Pulihkan', 'success'],
            $a->log_name === 'dokumen' && str_starts_with($a->description, 'Unduh') => ['Unduh dokumen', 'warning'],
            $a->log_name === 'dokumen' && in_array($a->description, ['Lihat dokumen', 'Tampilkan NIK'], true) => ['Lihat dokumen', 'warning'],
            $a->log_name === 'laporan' => ['Unduh', 'warning'],
            in_array($a->log_name, ['pengaturan', 'akun'], true) => ['Pengaturan', 'gray'],
            $a->log_name === 'privasi' => ['Privasi', 'danger'],
            default => [ucfirst((string) $a->log_name), 'gray'],
        };
    }

    public static function objek(Activity $a): string
    {
        if (! $a->subject_type) {
            $p = $a->properties?->all() ?? [];

            return match (true) {
                isset($p['kunci']) => 'Pengaturan '.str_replace('_', ' ', $p['kunci']),
                isset($p['periode']) => 'Laporan '.$p['periode'],
                isset($p['nama']) => (string) $p['nama'],
                default => '-',
            };
        }
        $jenis = self::OBJEK[$a->subject_type] ?? $a->subject_type;
        /** @var Model|null $s */
        $s = $a->subject;
        if (! $s) {
            return $jenis.' #'.$a->subject_id;
        }
        $nama = match ($a->subject_type) {
            'unit' => $s->namaLengkap(),
            'tenant_document' => ($s->type?->nama ?? 'Dokumen').' '.($s->tenant?->nama ?? ''),
            'occupancy' => $s->tenant?->nama,
            'bill' => $s->kode.' '.$s->lease?->unit?->namaLengkap(),
            default => $s->getAttributes()['kode'] ?? $s->getAttributes()['nama'] ?? null,
        };

        return trim($jenis.' '.$nama);
    }

    private static function nilai(string $kunci, mixed $v): string
    {
        return match (true) {
            $v === null || $v === '' => 'kosong',
            is_bool($v) => $v ? 'ya' : 'tidak',
            is_array($v) => collect($v)->map(fn ($x, $k) => is_bool($x) ? ($x ? $k : null) : (is_scalar($x) ? $x : null))->filter()->implode(', ') ?: 'kosong',
            in_array($kunci, ['jumlah', 'terbayar', 'harga', 'harga_sewa', 'deposit', 'tarif'], true) && is_numeric($v) => Format::rupiah($v),
            default => str_replace('_', ' ', (string) $v),
        };
    }

    /** @return list<string> baris "kolom: lama menjadi baru" */
    public static function perubahan(Activity $a): array
    {
        $c = $a->attribute_changes?->all() ?? [];
        $baru = (array) ($c['attributes'] ?? []);
        $lama = (array) ($c['old'] ?? []);
        $baris = [];
        foreach ($baru as $k => $v) {
            if (in_array($k, self::ABAIKAN, true)) {
                continue;
            }
            $label = ucfirst(str_replace('_', ' ', $k));
            $baris[] = array_key_exists($k, $lama)
                ? $label.': '.self::nilai($k, $lama[$k]).' menjadi '.self::nilai($k, $v)
                : $label.': '.self::nilai($k, $v);
        }

        return $baris;
    }

    public static function ringkas(Activity $a): string
    {
        if ($a->event === 'created') {
            return 'Data baru';
        }
        if ($a->event === 'deleted' || $a->event === 'restored') {
            return '-';
        }
        $baris = self::perubahan($a);
        if ($baris) {
            return $baris[0].(count($baris) > 1 ? ', dan '.(count($baris) - 1).' lainnya' : '');
        }
        $p = collect($a->properties?->all() ?? [])->except(self::ABAIKAN);
        $tambahan = $p->only(['alasan', 'jumlah_file', 'email'])->map(fn ($v, $k) => ucfirst(str_replace('_', ' ', $k)).' '.(is_scalar($v) ? $v : ''))->implode(', ');
        if ($a->log_name === 'keamanan' && $a->description === 'Masuk') {
            return ($p->get('ingat') ? 'Ingat perangkat' : 'Berhasil').($tambahan ? ', '.$tambahan : '');
        }

        return $a->description.($tambahan ? '. '.$tambahan : '');
    }

    public function table(Table $table): Table
    {
        return $table
            ->query(Activity::query()->with(['causer', 'subject']))
            ->defaultSort(fn (Builder $query) => $query->orderByDesc('created_at')->orderByDesc('id'))
            ->defaultPaginationPageOption(25)
            ->paginationPageOptions([25, 50, 100])
            ->columns([
                TextColumn::make('created_at')->label('Waktu')->formatStateUsing(fn ($state) => Format::waktu($state))->wrap(false),
                TextColumn::make('pengguna')->label('Pengguna')->state(fn (Activity $record) => $record->causer?->nama ?? 'Sistem'),
                TextColumn::make('aksi')->label('Aksi')->badge()
                    ->state(fn (Activity $record) => self::aksi($record)[0])
                    ->color(fn (Activity $record) => self::aksi($record)[1]),
                TextColumn::make('objek')->label('Objek')->state(fn (Activity $record) => self::objek($record))->wrap(),
                TextColumn::make('ip')->label('IP')->state(fn (Activity $record) => Format::samarkanIp($record->properties?->get('ip'))),
                TextColumn::make('perangkat')->label('Perangkat')->state(fn (Activity $record) => Format::perangkat($record->properties?->get('perangkat'))),
                TextColumn::make('detail')->label('Detail perubahan')->state(fn (Activity $record) => self::ringkas($record))->wrap()->limit(90),
            ])
            ->filters([
                FilterPeriode::make('created_at', 'Tanggal', '1b'),
                SelectFilter::make('pengguna')->label('Pengguna')
                    ->options(fn () => User::query()->orderBy('nama')->pluck('nama', 'id')->all() + ['sistem' => 'Sistem'])
                    ->query(fn (Builder $query, array $data) => match ($data['value'] ?? null) {
                        null, '' => $query,
                        'sistem' => $query->whereNull('causer_id'),
                        default => $query->where('causer_type', 'user')->where('causer_id', (int) $data['value']),
                    }),
                SelectFilter::make('jenis')->label('Jenis aksi')->options(self::JENIS)
                    ->query(fn (Builder $query, array $data) => match ($data['value'] ?? null) {
                        'login' => $query->where('log_name', 'keamanan'),
                        'tambah' => $query->where('event', 'created'),
                        'ubah' => $query->where('event', 'updated'),
                        'hapus' => $query->where('event', 'deleted'),
                        'dokumen' => $query->where('log_name', 'dokumen')->whereNull('event'),
                        'unduh' => $query->where('log_name', 'laporan'),
                        'pengaturan' => $query->whereIn('log_name', ['pengaturan', 'akun']),
                        'privasi' => $query->where('log_name', 'privasi'),
                        default => $query,
                    }),
            ])
            ->filtersFormColumns(2)
            ->recordActions([
                Action::make('lihat')->label('Lihat detail')->icon(Heroicon::OutlinedEye)->iconButton()->color('gray')
                    ->modalHeading(fn (Activity $record) => self::aksi($record)[0].': '.self::objek($record))
                    ->modalContent(fn (Activity $record) => view('filament.pengaturan.detail-aktivitas', ['a' => $record]))
                    ->modalSubmitAction(false)->modalCancelActionLabel('Tutup')->slideOver(),
            ])
            ->emptyStateHeading('Belum ada aktivitas pada periode ini');
    }
}
