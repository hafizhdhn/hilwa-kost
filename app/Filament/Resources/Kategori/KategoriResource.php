<?php

namespace App\Filament\Resources\Kategori;

use App\Models\Category;
use App\Services\Audit;
use Filament\Actions\Action;
use Filament\Actions\DeleteAction;
use Filament\Forms\Components\TextInput;
use Filament\Notifications\Notification;
use Filament\Resources\Resource;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Validation\Rules\Unique;

/** P17 Kategori (FR-39, BR-29): yang sudah dipakai hanya bisa dinonaktifkan, kategori sistem terkunci. */
class KategoriResource extends Resource
{
    protected static ?string $model = Category::class;

    protected static ?string $slug = 'kategori';

    protected static ?string $modelLabel = 'kategori';

    protected static ?string $pluralModelLabel = 'kategori';

    protected static ?string $breadcrumb = 'Kategori';

    protected static bool $shouldRegisterNavigation = false;

    public static function fieldNama(callable $jenis, ?Category $abaikan = null): TextInput
    {
        return TextInput::make('nama')->label('Nama kategori')->required()->maxLength(60)
            ->unique(Category::class, 'nama', ignorable: $abaikan, modifyRuleUsing: fn (Unique $rule) => $rule->where('jenis', $jenis()))
            ->validationMessages(['unique' => 'Nama kategori ini sudah ada.']);
    }

    public static function table(Table $table): Table
    {
        return $table
            ->modifyQueryUsing(fn (Builder $query) => $query->withCount([
                'incomes' => fn ($q) => $q->withTrashed(),
                'expenses' => fn ($q) => $q->withTrashed(),
            ]))
            ->defaultSort(fn (Builder $query) => $query->orderByDesc('aktif')->orderByRaw("case when nama = 'Lainnya' then 1 else 0 end")->orderBy('nama'))
            ->paginated(false)
            ->columns([
                TextColumn::make('nama')->label('Nama kategori')->weight('semibold')
                    ->description(fn (Category $record) => $record->sistem ? 'Kategori sistem, terisi otomatis' : null),
                TextColumn::make('jumlah')->label('Jumlah transaksi')->alignEnd()->numeric()
                    ->state(fn (Category $record) => $record->incomes_count + $record->expenses_count),
                TextColumn::make('aktif')->label('Status')->badge()
                    ->formatStateUsing(fn (bool $state) => $state ? 'Aktif' : 'Nonaktif')
                    ->color(fn (bool $state) => $state ? 'success' : 'gray'),
            ])
            ->recordActions([
                Action::make('ubahNama')->label('Ubah nama')->icon(Heroicon::OutlinedPencilSquare)->link()
                    ->visible(fn (Category $record) => ! $record->sistem)
                    ->modalHeading('Ubah nama kategori')->modalWidth('md')->modalSubmitActionLabel('Simpan')
                    ->fillForm(fn (Category $record) => ['nama' => $record->nama])
                    ->schema(fn (Category $record) => [self::fieldNama(fn () => $record->jenis, $record)])
                    ->action(function (Category $record, array $data) {
                        $record->update(['nama' => trim($data['nama'])]);
                        Notification::make()->success()->title('Nama kategori diubah')->send();
                    }),
                Action::make('aktifkan')->link()
                    ->label(fn (Category $record) => $record->aktif ? 'Nonaktifkan' : 'Aktifkan')
                    ->color(fn (Category $record) => $record->aktif ? 'gray' : 'primary')
                    ->visible(fn (Category $record) => ! $record->sistem)
                    ->requiresConfirmation(fn (Category $record) => $record->aktif)
                    ->modalHeading(fn (Category $record) => 'Nonaktifkan '.$record->nama.'?')
                    ->modalDescription('Kategori tidak muncul lagi saat mencatat transaksi baru. Transaksi lama tetap memakai kategori ini.')
                    ->modalSubmitActionLabel('Nonaktifkan')
                    ->action(function (Category $record) {
                        $record->update(['aktif' => ! $record->aktif]);
                        Notification::make()->success()->title($record->aktif ? 'Kategori diaktifkan' : 'Kategori dinonaktifkan')->send();
                    }),
                DeleteAction::make()->label('Hapus')->link()
                    ->visible(fn (Category $record) => ! $record->sistem && $record->incomes_count + $record->expenses_count === 0)
                    ->modalHeading(fn (Category $record) => 'Hapus kategori '.$record->nama.'?')
                    ->modalDescription('Kategori ini belum pernah dipakai, jadi bisa dihapus.')
                    ->successNotificationTitle('Kategori dihapus')
                    ->before(function (DeleteAction $action, Category $record) {
                        // Pengaman: jangan hapus kategori sistem atau yang sudah dipakai (BR-29).
                        if ($record->sistem || $record->jumlahTransaksi() > 0) {
                            Notification::make()->danger()->title('Kategori sudah dipakai, hanya bisa dinonaktifkan')->send();
                            $action->cancel();
                        }
                    })
                    ->after(fn (Category $record) => Audit::catat('kategori', 'Kategori dihapus', null, ['nama' => $record->nama, 'jenis' => $record->jenis])),
            ])
            ->emptyStateHeading('Belum ada kategori');
    }

    public static function getPages(): array
    {
        return ['index' => Pages\KelolaKategori::route('/')];
    }
}
