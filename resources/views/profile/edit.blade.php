<x-dashboard-layout title="Profil Akun" breadcrumb="Pengaturan Profil">
    <div class="max-w-4xl mx-auto space-y-6">
        <div class="bg-white rounded-3xl border border-slate-200/80 shadow-sm p-6 sm:p-8">
            <h1 class="font-display text-2xl font-extrabold text-slate-900 tracking-tight">Pengaturan Profil Akun</h1>
            <p class="text-sm text-slate-600 mt-1">Kelola informasi pribadi, alamat email terverifikasi, dan keamanan kata sandi akun Anda.</p>
        </div>

        <div class="p-6 sm:p-8 bg-white border border-slate-200/80 shadow-sm rounded-3xl">
            <div class="max-w-xl">
                @include('profile.partials.update-profile-information-form')
            </div>
        </div>

        <div class="p-6 sm:p-8 bg-white border border-slate-200/80 shadow-sm rounded-3xl">
            <div class="max-w-xl">
                @include('profile.partials.update-password-form')
            </div>
        </div>

        @if(auth()->user()->role === null || auth()->user()->isCustomer())
            <div class="p-6 sm:p-8 bg-white border border-slate-200/80 shadow-sm rounded-3xl">
                <div class="max-w-xl">
                    @include('profile.partials.delete-user-form')
                </div>
            </div>
        @else
            <div class="p-6 sm:p-8 bg-slate-50 border border-slate-200/80 rounded-3xl">
                <h2 class="text-base font-bold text-slate-900">Pengelolaan Status Akun Staf</h2>
                <p class="text-xs text-slate-600 mt-1">
                    Akun staf internal (<strong>{{ auth()->user()->role?->label() ?? 'Staf' }}</strong>) dilindungi dari penghapusan mandiri demi menjaga integritas log operasional. Hubungi <strong>Kepala Cabang</strong> jika akun perlu dinonaktifkan.
                </p>
            </div>
        @endif
    </div>
</x-dashboard-layout>
