// Progressive enhancement only. All page content lives in the HTML.
if (window.lucide) window.lucide.createIcons();

async function copyText(text) {
    if (navigator.clipboard && navigator.clipboard.writeText) {
        try {
            await navigator.clipboard.writeText(text);
            return true;
        } catch (e) {
            // Falls back below.
        }
    }
    const textarea = document.createElement("textarea");
    textarea.value = text;
    textarea.style.position = "fixed";
    textarea.style.opacity = "0";
    document.body.appendChild(textarea);
    textarea.select();
    try {
        return document.execCommand("copy");
    } finally {
        document.body.removeChild(textarea);
    }
}

// Every button with a data-copy attribute copies it: the terminal on the
// home page, the code blocks on the install page.
document.querySelectorAll("[data-copy]").forEach((button) => {
    const label = button.querySelector("span");
    const idleLabel = label ? label.textContent : "";
    const idleTitle = button.getAttribute("title");
    button.addEventListener("click", async () => {
        const text = button.getAttribute("data-copy");
        if (!text || !(await copyText(text))) return;
        button.classList.add("copied");
        if (label) label.textContent = "Copied";
        if (idleTitle) button.setAttribute("title", "Copied!");
        setTimeout(() => {
            button.classList.remove("copied");
            if (label) label.textContent = idleLabel;
            if (idleTitle) button.setAttribute("title", idleTitle);
        }, 2000);
    });
});
