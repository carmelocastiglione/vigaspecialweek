@auth
    <x-layouts::app title="Richieste supporto">
        @include('support-requests.form')
    </x-layouts::app>
@else
    <x-layouts::auth title="Richieste supporto">
        @include('support-requests.form')
    </x-layouts::auth>
@endauth
