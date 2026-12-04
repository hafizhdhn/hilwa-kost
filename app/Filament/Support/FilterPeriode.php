<?php

namespace App\Filament\Support;

use App\Support\Format;
use App\Support\Periode;
use Filament\Forms\Components\DatePicker;
use Filament\Forms\Components\ToggleButtons;
use Filament\Schemas\Components\Utilities\Get;
use Filament\Schemas\Components\Utilities\Set;
use Filament\Tables\Filters\Filter;
use Illuminate\Database\Eloquent\Builder;

/** Pemilih periode bersama (IA Bagian 8, BR-27, BR-28): aksi cepat 1, 3, 6, 12 bulan atau tanggal bebas. */
final class FilterPeriode
{
    public static function make(string $kolom, string $label = 'Periode', ?string $bawaan = null): Filter
    {
        return Filter::make('periode')
            ->label($label)
            ->schema([
                ToggleButtons::make('cepat')->label($label)->inline()
                    ->options(Periode::LABEL + ['bebas' => 'Tanggal bebas'])
                    ->default($bawaan)
                    ->live()
                    ->afterStateUpdated(function (?string $state, Set $set) {
                        if ($state && $state !== 'bebas') {
                            $p = Periode::aksiCepat($state);
                            $set('dari', $p->dari->toDateString());
                            $set('sampai', $p->sampai->toDateString());
                        }
                    }),
                DatePicker::make('dari')->label('Dari')->native(false)->displayFormat('j M Y')->closeOnDateSelection()
                    ->live()->afterStateUpdated(fn (Set $set) => $set('cepat', 'bebas')),
                DatePicker::make('sampai')->label('Sampai')->native(false)->displayFormat('j M Y')->closeOnDateSelection()
                    ->afterOrEqual('dari')->live()->afterStateUpdated(fn (Set $set) => $set('cepat', 'bebas')),
            ])
            ->columns(2)
            ->columnSpan(2)
            ->query(function (Builder $query, array $data) use ($kolom) {
                [$dari, $sampai] = self::rentang($data);

                return $query
                    ->when($dari, fn ($w) => $w->whereDate($kolom, '>=', $dari))
                    ->when($sampai, fn ($w) => $w->whereDate($kolom, '<=', $sampai));
            })
            ->indicateUsing(function (array $data) {
                [$dari, $sampai] = self::rentang($data);
                if (! $dari && ! $sampai) {
                    return null;
                }

                return 'Periode: '.($dari ? Format::tanggal($dari) : 'awal').' sampai '.($sampai ? Format::tanggal($sampai) : 'sekarang');
            });
    }

    /** @return array{0: ?string, 1: ?string} */
    public static function rentang(array $data): array
    {
        $cepat = $data['cepat'] ?? null;
        if ($cepat && $cepat !== 'bebas' && empty($data['dari'])) {
            $p = Periode::aksiCepat($cepat);

            return [$p->dari->toDateString(), $p->sampai->toDateString()];
        }

        return [$data['dari'] ?? null, $data['sampai'] ?? null];
    }
}
