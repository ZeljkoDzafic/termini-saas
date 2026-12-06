/*
 * Livewire 3 vec nosi i pokrece svoju kopiju Alpine.js preko @livewireScripts — zato ovdje NE
 * uvozimo zaseban 'alpinejs' paket niti pozivamo Alpine.start() (dvije instance bi se sudarile,
 * poznat i dobro dokumentovan Livewire+Alpine problem). Ovaj fajl je Vite ulazna tacka za
 * registraciju DODATNIH Alpine komponenti preko 'alpine:init' dogadjaja, koji Livewire emituje
 * tacno prije nego sto pokrene vec ucitanu (window.Alpine) instancu.
 */
document.addEventListener('alpine:init', () => {
    Alpine.data('geolocationButton', () => ({
        useMyLocation() {
            if (!navigator.geolocation) {
                return;
            }

            navigator.geolocation.getCurrentPosition(
                (position) => this.$wire.useMyLocation(position.coords.latitude, position.coords.longitude),
                () => {},
            );
        },
    }));
});
