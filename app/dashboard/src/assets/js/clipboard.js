// Copy buttons and the colours of the code blocks, for the dashboard and the onboarding.
const ClipboardHelper = {
  copy(text, btnElement) {
    if (!text) return;

    const doSuccess = () => {
      if (!btnElement) return;
      const copyIcon = btnElement.querySelector(".copy-icon");
      const checkIcon = btnElement.querySelector(".check-icon");
      const copyText = btnElement.querySelector(".copy-text");

      btnElement.classList.add("copied");
      if (copyIcon) copyIcon.style.display = "none";
      if (checkIcon) checkIcon.style.display = "inline-block";
      if (copyText) copyText.textContent = "Copied!";

      clearTimeout(btnElement._copyTimer);
      btnElement._copyTimer = setTimeout(() => {
        btnElement.classList.remove("copied");
        if (copyIcon) copyIcon.style.display = "inline-block";
        if (checkIcon) checkIcon.style.display = "none";
        if (copyText) copyText.textContent = "Copy";
      }, 2000);
    };

    if (navigator.clipboard && navigator.clipboard.writeText) {
      navigator.clipboard
        .writeText(text)
        .then(doSuccess)
        .catch(() => {
          this.fallbackCopy(text, doSuccess);
        });
    } else {
      this.fallbackCopy(text, doSuccess);
    }
  },

  fallbackCopy(text, callback) {
    const ta = document.createElement("textarea");
    ta.value = text;
    ta.style.position = "fixed";
    ta.style.top = "-9999px";
    ta.style.left = "-9999px";
    ta.style.opacity = "0";
    document.body.appendChild(ta);
    ta.focus();
    ta.select();
    try {
      document.execCommand("copy");
      if (callback) callback();
    } catch (e) {
      console.error("Copy failed", e);
    }
    document.body.removeChild(ta);
  },

  highlightJson(jsonStr) {
    if (typeof jsonStr !== "string") {
      jsonStr = JSON.stringify(jsonStr, null, 2);
    }
    const escaped = jsonStr
      .replace(/&/g, "&amp;")
      .replace(/</g, "&lt;")
      .replace(/>/g, "&gt;");

    return escaped.replace(
      /("(\\u[a-zA-Z0-9]{4}|\\[^u]|[^\\"])*"(\s*:)?|\b(true|false|null)\b|-?\d+(?:\.\d*)?(?:[eE][+\-]?\d+)?)/g,
      (match) => {
        let cls = "json-number";
        if (/^"/.test(match)) {
          if (/:$/.test(match)) {
            cls = "json-key";
          } else {
            cls = "json-string";
          }
        } else if (/true|false/.test(match)) {
          cls = "json-boolean";
        } else if (/null/.test(match)) {
          cls = "json-null";
        }
        return `<span class="${cls}">${match}</span>`;
      },
    );
  },

  highlightHtml(htmlStr) {
    const escaped = String(htmlStr)
      .replace(/&/g, "&amp;")
      .replace(/</g, "&lt;")
      .replace(/>/g, "&gt;");

    return (
      escaped
        // .replace(/(&lt;\/?[a-z0-9-]+|&gt;)/gi, '<span class="html-tag">$1</span>')
        .replace(
          /([a-z0-9_-]+)=(&quot;.*?&quot;|&#39;.*?&#39;|".*?"|'.*?')/gi,
          '<span class="html-attr">$1</span>=<span class="html-val">$2</span>',
        )
    );
  },

  init() {
    document.addEventListener("click", (e) => {
      const btn = e.target.closest(".btn-copy-code");
      if (!btn) return;
      e.preventDefault();
      const targetSelector = btn.dataset.copyTarget;
      let textToCopy = "";
      if (targetSelector) {
        const target = document.querySelector(targetSelector);
        if (target) {
          textToCopy =
            target.dataset.rawText || target.innerText || target.textContent;
        }
      } else if (btn.dataset.copyText) {
        textToCopy = btn.dataset.copyText;
      }
      if (textToCopy) {
        this.copy(textToCopy.trim(), btn);
      }
    });
  },
};

window.ClipboardHelper = ClipboardHelper;
