<x-virtpanel::layout :server="$server" :service="$service">
    <x-virtpanel::console-shell :server="$server" :service="$service" :consoleEnabled="$consoleEnabled" :relayConfigured="$consoleRelayConfigured" />
</x-virtpanel::layout>
