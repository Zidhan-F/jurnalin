{{-- Gambar di samping judul dashboard: foto profil sendiri bila ada, selain itu karakter peran.
     Dekoratif (alt kosong, nama sudah tertulis di judul), ukuran tetap agar tidak menggeser tata letak. --}}
@props(['role', 'size' => 56, 'user' => null])
@if(! empty($user?->avatar_path))
    <img src="/media/{{ $user->avatar_path }}" width="{{ $size }}" height="{{ $size }}" alt="" decoding="async" {{ $attributes->class(['role-character', 'object-cover']) }}>
@else
    <img src="{{ \App\Support\Mascot::role($role) }}" width="{{ $size }}" height="{{ $size }}" alt="" decoding="async" {{ $attributes->class('role-character') }}>
@endif
