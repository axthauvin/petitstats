// Last step of the onboarding: copy the tracking tag, then wait for the first visit.
(() => {
    const API = '/dashboard/src/api/sites.php';
    const status = document.getElementById('firstVisit');
    const refused = document.getElementById('refusedVisit');
    const allow = document.getElementById('allowHost');
    const tag = document.getElementById('trackingTag');
    let install = {};

    tag.innerHTML = ClipboardHelper.highlightHtml(tag.textContent);
    ClipboardHelper.init();

    const setStatus = (title, detail) => {
        status.querySelector('strong').textContent = title;
        status.querySelector('small').textContent = detail;
    };

    const showReceived = () => {
        status.classList.add('is-received');
        setStatus('Your first visit is in', install.allow_localhost
            ? `If you tested on localhost, add the tag to ${install.domain} too.`
            : 'The tag works.');
        document.getElementById('installTitle').textContent = 'You are all set';
        document.getElementById('installLead').textContent = 'Your visits now show up in your dashboard.';
        document.getElementById('tagBlock').hidden = true;
        document.getElementById('tagHelp').hidden = true;
        document.getElementById('backLink').hidden = true;
        document.querySelector('.progress .is-current').className = 'is-done';
        document.getElementById('openDashboard').hidden = false;
    };

    // The tag works, only the domain it runs on is not accepted yet.
    const showRefused = () => {
        const host = install.refused_host;
        refused.hidden = !host;
        status.hidden = Boolean(host);
        if (!host) return;
        refused.querySelector('strong').textContent = `A visit from ${host} was not counted`;
        refused.querySelector('p').textContent = install.refused_is_local
            ? `Your tag works, but this website only accepts visits from ${install.domain}. You can allow localhost for your tests, then turn it off in Settings, under Tracking.`
            : `Your tag works, but this website only accepts visits from ${install.domain}. Allow ${host} if it is yours.`;
        allow.textContent = install.refused_is_local ? 'Allow localhost' : `Allow ${host}`;
    };

    const check = async () => {
        if (!document.hidden && !allow.disabled) {
            try {
                const response = await fetch(`${API}?action=install-status&id=${encodeURIComponent(status.dataset.site)}`);
                // Allowed while this answer was on its way: it is out of date.
                if (response.ok && !allow.disabled) {
                    install = await response.json();
                    showRefused();
                    if (install.received) {
                        refused.hidden = true;
                        status.hidden = false;
                        return showReceived();
                    }
                }
            } catch {
                // The next check tries again.
            }
        }
        setTimeout(check, 3000);
    };

    allow.addEventListener('click', async () => {
        const host = install.refused_host;
        allow.disabled = true;
        try {
            const response = await fetch(API, {
                method: 'PATCH',
                headers: { 'Content-Type': 'application/json', 'X-CSRF-Token': refused.dataset.csrf },
                body: JSON.stringify({
                    id: status.dataset.site,
                    ...(install.refused_is_local ? { allow_localhost: true } : { allowed_domains: [...install.allowed_domains, host] }),
                }),
            });
            if (!response.ok) throw new Error();
            refused.hidden = true;
            status.hidden = false;
            setStatus(`${host} is allowed`, 'Reload your page to send the visit again.');
        } catch {
            refused.querySelector('p').textContent = 'This could not be saved. Please try again.';
        }
        allow.disabled = false;
    });

    check();
})();
