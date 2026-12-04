<?php

namespace App\Filament\Support;

use App\Models\Attachment;
use App\Models\Category;
use App\Models\Payment;
use App\Models\Property;
use App\Models\Unit;
use App\Support\Format;
use Filament\Actions\Action;
use Filament\Actions\DeleteAction;
use Filament\Actions\RestoreAction;
use Filament\Forms\Components\Select;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\Summarizers\Sum;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\BaseFilter;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Filters\TernaryFilter;
use Filament\Tables\Filters\TrashedFilter;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Collection;

/** Bagian bersama P13 sampai P16: kolom jumlah dengan total, filter, bukti, arsip. */
final class Keuangan
{
    public static function kolomJumlah(): TextColumn
    {
        return TextColumn::make('jumlah')->label('Jumlah')->alignEnd()->sortable()->weight('semibold')
            ->formatStateUsing(fn ($state) => Format::rupiah($state))
            ->summarize(Sum::make()->label('Total')->formatStateUsing(fn ($state) => Format::rupiah($state)));
    }

    public static function kolomBukti(?callable $adaBukti = null): TextColumn
    {
        return TextColumn::make('bukti')->label('Bukti')->badge()
            ->state(fn (Model $record) => ($adaBukti ? $adaBukti($record) : $record->attachments_count > 0) ? 'Ada' : 'Bukti belum ada')
            ->color(fn ($state) => $state === 'Ada' ? 'success' : 'warning')
            ->icon(fn ($state) => $state === 'Ada' ? Heroicon::OutlinedPaperClip : Heroicon::OutlinedExclamationTriangle);
    }

    /** @return list<BaseFilter> */
    public static function filterUmum(string $jenisKategori, bool $denganUmum): array
    {
        return [
            FilterPeriode::make('tanggal', 'Tanggal', '1b'),
            SelectFilter::make('property_id')->label('Properti')
                ->options(fn () => Property::query()->pluck('nama', 'id')->all() + ($denganUmum ? ['umum' => 'Umum'] : []))
                ->query(fn (Builder $query, array $data) => match ($data['value'] ?? null) {
                    null, '' => $query,
                    'umum' => $query->whereNull('property_id'),
                    default => $query->where('property_id', $data['value']),
                }),
            SelectFilter::make('category_id')->label('Kategori')
                ->options(fn () => Category::query()->where('jenis', $jenisKategori)->orderBy('nama')->pluck('nama', 'id')->all()),
            SelectFilter::make('metode')->label('Metode')->options(Payment::METODE),
            TernaryFilter::make('bukti')->label('Bukti')->trueLabel('Ada bukti')->falseLabel('Bukti belum ada')
                ->queries(
                    true: fn (Builder $query) => $query->where(fn ($w) => $w->whereHas('attachments')
                        ->when($jenisKategori === 'pemasukan', fn ($x) => $x->orWhereHas('payment.attachments'))),
                    false: fn (Builder $query) => $query->whereDoesntHave('attachments')
                        ->when($jenisKategori === 'pemasukan', fn ($x) => $x->whereDoesntHave('payment.attachments')),
                ),
            TrashedFilter::make()->label('Arsip')->placeholder('Tanpa yang diarsipkan')->trueLabel('Semua, termasuk arsip')->falseLabel('Hanya arsip'),
        ];
    }

    /** Kategori sistem (sewa, deposit, pengembalian deposit) hanya diisi otomatis oleh sistem, jadi tidak ditawarkan. */
    public static function opsiKategori(string $jenis, ?int $kecuali = null): array
    {
        return Category::query()->where('jenis', $jenis)
            ->where(fn ($q) => $q->where(fn ($w) => $w->where('aktif', true)->whereNull('kunci_sistem'))->when($kecuali, fn ($w, $id) => $w->orWhere('id', $id)))
            ->orderByRaw("case when nama = 'Lainnya' then 1 else 0 end")->orderBy('nama')->pluck('nama', 'id')->all();
    }

    public static function pilihKategori(string $jenis): Select
    {
        return Select::make('category_id')->label('Kategori')->required()->native(false)->searchable()
            ->options(fn (?Model $record) => self::opsiKategori($jenis, $record?->category_id))
            ->in(fn (?Model $record) => array_keys(self::opsiKategori($jenis, $record?->category_id)));
    }

    /** @return array<int, string> */
    public static function opsiUnit(?int $propertyId): array
    {
        return Unit::query()->with('property')->when($propertyId, fn ($q) => $q->where('property_id', $propertyId))
            ->orderBy('property_id')->orderBy('nomor')->get()
            ->mapWithKeys(fn (Unit $u) => [$u->id => $u->namaLengkap().($propertyId ? '' : ' ('.$u->property->nama.')')])->all();
    }

    public static function aksiLihat(callable $baris, callable $bukti): Action
    {
        return Action::make('lihat')->label('Lihat')->icon(Heroicon::OutlinedEye)->color('gray')
            ->modalHeading(fn (Model $record) => $record->kode)
            ->modalContent(fn (Model $record) => view('filament.komponen.detail-transaksi', ['t' => $record, 'baris' => $baris($record), 'bukti' => $bukti($record)]))
            ->modalSubmitAction(false)->modalCancelActionLabel('Tutup')->slideOver();
    }

    public static function aksiArsip(?callable $boleh = null): DeleteAction
    {
        return DeleteAction::make()->label('Arsipkan')->icon(Heroicon::OutlinedArchiveBox)
            ->modalHeading('Arsipkan transaksi?')
            ->modalDescription('Transaksi tidak dihitung di laporan, tetapi tetap tersimpan dan bisa dipulihkan.')
            ->modalSubmitActionLabel('Arsipkan')
            ->successNotificationTitle('Transaksi diarsipkan')
            ->visible(fn (Model $record) => ! $record->trashed() && (! $boleh || $boleh($record)));
    }

    public static function aksiPulihkan(): RestoreAction
    {
        return RestoreAction::make()->label('Pulihkan')->successNotificationTitle('Transaksi dipulihkan');
    }

    /** @param Collection<int, Attachment> ...$kumpulan */
    public static function gabungBukti(Collection ...$kumpulan): Collection
    {
        return collect($kumpulan)->flatten(1)->values();
    }
}
