// Website step of the onboarding: tidies the domain and shows the website's own icon while it is typed.
(() => {
    const domain = document.querySelector('input[name="domain"]');
    const icon = document.getElementById('siteIcon');
    const globe = icon.innerHTML;
    let shown = '';
    let timer = 0;

    const loadIcon = (host) => {
        const image = new Image(16, 16);
        image.alt = '';
        // The domain may have changed while the icon was loading.
        image.addEventListener('load', () => { if (shown === host) icon.replaceChildren(image); });
        image.addEventListener('error', () => { if (shown === host) icon.innerHTML = globe; });
        image.src = `https://www.google.com/s2/favicons?domain=${encodeURIComponent(host)}&sz=64`;
    };

    const update = () => {
        // The field already shows https://, so a pasted address loses its own.
        const bare = domain.value.replace(/^\s*https?:\/\//i, '');
        if (bare !== domain.value) domain.value = bare;

        const host = bare.trim().toLowerCase().split(/[/?#:]/)[0];
        if (host === shown) return;
        shown = host;
        clearTimeout(timer);
        if (!/^[^\s.]+(\.[^\s.]+)*\.[^\s.\d]{2,}$/.test(host)) {
            icon.innerHTML = globe;
            return;
        }
        icon.innerHTML = '<span class="site-icon-loader"></span>';
        // A short pause in the typing, so that not every letter asks for an icon.
        timer = setTimeout(() => loadIcon(host), 350);
    };

    domain.addEventListener('input', update);
    update();
})();
