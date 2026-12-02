<x-proxmoxve::layout :server="$server" :service="$service">
    <x-proxmoxve::console-shell :server="$server" :service="$service" :consoleEnabled="$consoleEnabled" />
</x-proxmoxve::layout>
