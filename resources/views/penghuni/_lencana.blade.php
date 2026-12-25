@php($s = $t['telat'] > 0 ? 'terlambat' : $t['status'])
<span class="{{ ['lunas' => 'lencana-hijau', 'terlambat' => 'lencana-merah'][$s] ?? 'lencana-kuning' }} shrink-0 whitespace-nowrap"><span class="size-1.5 rounded-full bg-current" aria-hidden="true"></span>{{ \App\Models\Bill::STATUS[$s] }}</span>
