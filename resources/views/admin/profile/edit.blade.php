<x-layouts.admin title="My Profile" breadcrumb="System / Profile">
    <x-card class="max-w-xl">
        <form method="POST" action="{{ route('admin.profile.update') }}" class="space-y-4">
            @csrf
            @method('PUT')
            <div>
                <x-label for="name">Name</x-label>
                <x-input name="name" id="name" :value="old('name', $user->name)" required />
            </div>
            <div>
                <x-label>Email</x-label>
                <p class="text-sm text-graphite-500">{{ $user->email }}</p>
            </div>
            <div>
                <x-label for="current_password">Current password (only to change password)</x-label>
                <x-input type="password" name="current_password" id="current_password" autocomplete="current-password" />
            </div>
            <div>
                <x-label for="password">New password</x-label>
                <x-input type="password" name="password" id="password" autocomplete="new-password" />
            </div>
            <div>
                <x-label for="password_confirmation">Confirm new password</x-label>
                <x-input type="password" name="password_confirmation" id="password_confirmation" autocomplete="new-password" />
            </div>
            <x-button type="submit">Save profile</x-button>
        </form>
    </x-card>
</x-layouts.admin>
