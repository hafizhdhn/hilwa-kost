<?php

namespace App\Filament\Pages\Pengaturan;

use App\Models\DocumentType;
use App\Services\Audit;
use Filament\Actions\Action;
use Filament\Forms\Components\Field;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Notifications\Notification;
use Filament\Pages\Page;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Concerns\InteractsWithTable;
use Filament\Tables\Contracts\HasTable;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Validation\Rule;

/** P28 Jenis dokumen (FR-54): tanda wajib, jenis yang terpakai hanya bisa dinonaktifkan. */
class JenisDokumen extends Page implements HasTable
{
    use HalamanPengaturan, InteractsWithTable;

    protected string $view = 'filament.pengaturan.dokumen';

    protected static ?string $slug = 'pengaturan/dokumen';

    protected static bool $shouldRegisterNavigation = false;

    public function menuPengaturan(): string
    {
        return 'dokumen';
    }

    public function getSubheading(): ?string
    {
        return 'Jenis dokumen yang bisa diunggah untuk penghuni. Urutan di sini sama dengan urutan di formulir penghuni.';
    }

    /** @return list<Field> */
    private function skema(?DocumentType $jenis = null): array
    {
        return [
            TextInput::make('nama')->label('Nama jenis dokumen')->required()->maxLength(60)
                ->rule(fn () => Rule::unique('document_types', 'nama')->ignore($jenis?->id))
                ->validationMessages(['unique' => 'Jenis dokumen ini sudah ada.']),
            Toggle::make('wajib')->label('Wajib diunggah untuk penghuni baru')
                ->helperText('Penghuni tidak bisa disimpan tanpa dokumen wajib.'),
        ];
    }

    public function table(Table $table): Table
    {
        return $table
            ->query(DocumentType::query()->withCount(['documents' => fn ($q) => $q->where('status', '!=', 'dihapus')]))
            ->defaultSort(fn (Builder $query) => $query->orderBy('urutan')->orderBy('id'))
            ->reorderable('urutan')
            ->reorderRecordsTriggerAction(fn (Action $action, bool $isReordering) => $action->button()->color('gray')->outlined()
                ->label($isReordering ? 'Selesai mengatur urutan' : 'Atur urutan'))
            ->paginated(false)
            ->columns([
                TextColumn::make('nama')->label('Jenis dokumen')->weight('medium')
                    ->icon(fn (DocumentType $record) => $record->wajib ? Heroicon::OutlinedIdentification : Heroicon::OutlinedDocumentText)
                    ->iconColor('primary'),
                TextColumn::make('wajib')->label('Sifat')->badge()
                    ->formatStateUsing(fn ($state) => $state ? 'Wajib' : 'Opsional')->color(fn ($state) => $state ? 'warning' : 'gray'),
                TextColumn::make('documents_count')->label('Dipakai')->alignEnd()->formatStateUsing(fn ($state) => $state.' file'),
                TextColumn::make('aktif')->label('Status')->badge()
                    ->formatStateUsing(fn ($state) => $state ? 'Aktif' : 'Nonaktif')->color(fn ($state) => $state ? 'success' : 'gray'),
            ])
            ->recordActions([
                Action::make('ubah')->label('Ubah')->icon(Heroicon::OutlinedPencilSquare)->link()
                    ->modalHeading('Ubah jenis dokumen')->modalWidth('md')->modalSubmitActionLabel('Simpan')
                    ->fillForm(fn (DocumentType $record) => $record->only(['nama', 'wajib']))
                    ->schema(fn (DocumentType $record) => $this->skema($record))
                    ->action(function (DocumentType $record, array $data) {
                        $record->update(['nama' => trim($data['nama']), 'wajib' => (bool) $data['wajib']]);
                        Notification::make()->success()->title('Perubahan tersimpan')->send();
                    }),
                Action::make('nonaktifkan')->label('Nonaktifkan')->link()->color('gray')
                    ->visible(fn (DocumentType $record) => $record->aktif)
                    ->requiresConfirmation()->modalHeading(fn (DocumentType $record) => 'Nonaktifkan '.$record->nama.'?')
                    ->modalDescription('Jenis ini tidak ditawarkan lagi saat mengunggah dokumen. Dokumen yang sudah ada tetap tersimpan.')
                    ->modalSubmitActionLabel('Nonaktifkan')
                    ->action(function (DocumentType $record) {
                        $record->update(['aktif' => false]);
                        Notification::make()->success()->title($record->nama.' dinonaktifkan')->send();
                    }),
                Action::make('aktifkan')->label('Aktifkan')->link()
                    ->visible(fn (DocumentType $record) => ! $record->aktif)
                    ->action(function (DocumentType $record) {
                        $record->update(['aktif' => true]);
                        Notification::make()->success()->title($record->nama.' aktif lagi')->send();
                    }),
                Action::make('hapus')->label('Hapus')->link()->color('danger')
                    ->visible(fn (DocumentType $record) => ! $record->documents()->exists())
                    ->requiresConfirmation()->modalHeading(fn (DocumentType $record) => 'Hapus '.$record->nama.'?')
                    ->modalDescription('Jenis ini belum pernah dipakai, jadi bisa dihapus.')->modalSubmitActionLabel('Hapus')
                    ->action(function (DocumentType $record, Action $action) {
                        // Pemeriksaan ulang saat menghapus: jenis yang terpakai hanya boleh dinonaktifkan.
                        if ($record->documents()->exists()) {
                            Notification::make()->danger()->title('Sudah terpakai')->body('Jenis ini hanya bisa dinonaktifkan.')->send();
                            $action->cancel();
                        }
                        Audit::catat('pengaturan', 'Jenis dokumen dihapus', null, ['nama' => $record->nama], auth()->user());
                        $record->delete();
                        Notification::make()->success()->title('Jenis dokumen dihapus')->send();
                    }),
            ]);
    }

    protected function getHeaderActions(): array
    {
        return [
            Action::make('tambah')->label('Tambah jenis')->icon(Heroicon::OutlinedPlus)
                ->modalHeading('Tambah jenis dokumen')->modalWidth('md')->modalSubmitActionLabel('Simpan')
                ->schema(fn () => $this->skema())
                ->action(function (array $data) {
                    DocumentType::query()->create([
                        'nama' => trim($data['nama']), 'wajib' => (bool) $data['wajib'], 'aktif' => true,
                        'urutan' => (int) DocumentType::query()->max('urutan') + 1,
                    ]);
                    Notification::make()->success()->title('Jenis dokumen ditambahkan')->send();
                }),
        ];
    }
}
