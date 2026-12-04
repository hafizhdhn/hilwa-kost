<?php

namespace App\Filament\Pages\Laporan;

use App\Exports\LaporanJadi;
use App\Models\Category;
use App\Models\Property;
use App\Models\Unit;
use App\Support\Periode;
use Livewire\Attributes\Url;

/**
 * Pemilih periode (FR-42) dan filter laporan (properti, jenis, kategori, kamar) yang dipakai P18 sampai P20.
 * Nama properti sama dengan parameter LaporanController supaya tautan unduhan memakai filter yang sama.
 */
trait FilterLaporan
{
    #[Url]
    public string $cepat = '1b';

    #[Url(keep: true)]
    public ?string $dari = null;

    #[Url(keep: true)]
    public ?string $sampai = null;

    #[Url]
    public ?string $property_id = null;

    #[Url]
    public ?string $jenis = null;

    #[Url]
    public ?string $category_id = null;

    #[Url]
    public ?string $unit_id = null;

    public ?string $galatPeriode = null;

    public function mountFilterLaporan(): void
    {
        if (! isset(Periode::AKSI_CEPAT[$this->cepat])) {
            $this->cepat = filled($this->dari) && filled($this->sampai) ? '' : '1b';
        }
        if ($this->cepat !== '' || blank($this->dari) || blank($this->sampai)) {
            $this->isiDariCepat($this->cepat ?: '1b');
        }
        $this->periode();
        foreach (['property_id', 'category_id', 'unit_id'] as $k) {
            if (filled($this->{$k}) && ! ctype_digit((string) $this->{$k})) {
                $this->{$k} = null;
            }
        }
        if (filled($this->jenis) && ! isset(Property::JENIS[$this->jenis])) {
            $this->jenis = null;
        }
    }

    public function pilihCepat(string $kode): void
    {
        if (isset(Periode::AKSI_CEPAT[$kode])) {
            $this->isiDariCepat($kode);
            $this->galatPeriode = null;
            $this->setelahFilterBerubah();
        }
    }

    public function updatedDari(): void
    {
        $this->cepat = '';
        $this->periode();
        $this->setelahFilterBerubah();
    }

    public function updatedSampai(): void
    {
        $this->updatedDari();
    }

    public function updatedPropertyId(): void
    {
        $this->unit_id = null;
        $this->setelahFilterBerubah();
    }

    public function updatedJenis(): void
    {
        $this->setelahFilterBerubah();
    }

    public function updatedCategoryId(): void
    {
        $this->setelahFilterBerubah();
    }

    public function updatedUnitId(): void
    {
        $this->setelahFilterBerubah();
    }

    protected function setelahFilterBerubah(): void {}

    private function isiDariCepat(string $kode): void
    {
        $p = Periode::aksiCepat($kode);
        $this->cepat = $kode;
        $this->dari = $p->dari->toDateString();
        $this->sampai = $p->sampai->toDateString();
    }

    /** Periode yang sah. Bila tanggal bebas ditolak (BR-28), pesan tampil dan periode 1 Bulan dipakai. */
    public function periode(): Periode
    {
        try {
            $p = Periode::dariString($this->dari, $this->sampai);
            $this->galatPeriode = null;

            return $p;
        } catch (\Throwable $e) {
            $this->galatPeriode = $e instanceof \InvalidArgumentException ? $e->getMessage() : 'Tanggal tidak valid.';

            return Periode::aksiCepat('1b');
        }
    }

    /** @return array<string, int|string> */
    public function filter(): array
    {
        return array_filter([
            'property_id' => filled($this->property_id) ? (int) $this->property_id : null,
            'jenis' => $this->jenis ?: null,
            'category_id' => filled($this->category_id) ? (int) $this->category_id : null,
            'unit_id' => filled($this->unit_id) ? (int) $this->unit_id : null,
        ]);
    }

    /** Parameter query untuk tautan unduhan dan pindah halaman laporan. */
    public function kueri(): array
    {
        $p = $this->periode();
        $waktu = $this->cepat !== '' ? ['cepat' => $this->cepat] : ['dari' => $p->dari->toDateString(), 'sampai' => $p->sampai->toDateString()];

        return $waktu + $this->filter();
    }

    public function labelFilter(): string
    {
        return app(LaporanJadi::class)->labelFilter($this->filter());
    }

    /** @return array<string, mixed> */
    public function opsiFilter(): array
    {
        return [
            'properti' => Property::query()->orderBy('id')->pluck('nama', 'id')->all(),
            'jenis' => Property::JENIS,
            'kategori' => Category::query()->orderBy('jenis')->orderBy('nama')->get()->groupBy('jenis')
                ->map(fn ($g) => $g->pluck('nama', 'id')->all())->all(),
            'kamar' => Unit::query()->with('property')->when($this->property_id, fn ($q, $id) => $q->where('property_id', (int) $id))
                ->orderBy('property_id')->orderBy('nomor')->get()->mapWithKeys(fn (Unit $u) => [$u->id => $u->namaLengkap().($this->property_id ? '' : ', '.$u->property->nama)])->all(),
            'label_periode' => $this->periode()->label(),
            'cepat' => Periode::LABEL,
        ];
    }
}
