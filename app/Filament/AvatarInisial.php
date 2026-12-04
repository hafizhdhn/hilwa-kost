<?php

namespace App\Filament;

use App\Support\Format;
use Filament\AvatarProviders\Contracts\AvatarProvider;
use Filament\Facades\Filament;
use Illuminate\Database\Eloquent\Model;

/** Avatar inisial lokal (tanpa layanan luar, sesuai CSP dan aturan tanpa foto stok). */
class AvatarInisial implements AvatarProvider
{
    public function get(Model $record): string
    {
        $inisial = e(Format::inisial(Filament::getNameForDefaultAvatar($record)));
        $svg = '<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 64 64"><rect width="64" height="64" fill="#06292A"/>'
            .'<text x="50%" y="50%" dy=".35em" text-anchor="middle" font-family="Plus Jakarta Sans,Arial,sans-serif" font-size="26" font-weight="700" fill="#D3B587">'.$inisial.'</text></svg>';

        return 'data:image/svg+xml;base64,'.base64_encode($svg);
    }
}
