@if (session('status'))
    <div role="status" class="mb-6 rounded-xl border border-[#BFDCC8] bg-hijau-muda px-4 py-3 text-sm text-hijau">{{ session('status') }}</div>
@endif
@if ($errors->any())
    <div role="alert" class="mb-6 rounded-xl border border-[#F1C4C1] bg-merah-muda px-4 py-3 text-sm text-merah">{{ $errors->first() }}</div>
@endif
