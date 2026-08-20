(function () {
    const body = document.body;
    const menuButton = document.querySelector(".menu-toggle");
    const menu = document.querySelector(".site-menu");

    if (menuButton && menu) {
        menuButton.addEventListener("click", () => {
            const open = !body.classList.contains("menu-open");
            body.classList.toggle("menu-open", open);
            menuButton.setAttribute("aria-expanded", String(open));
        });

        menu.addEventListener("click", (event) => {
            if (event.target.matches("a")) {
                body.classList.remove("menu-open");
                menuButton.setAttribute("aria-expanded", "false");
            }
        });
    }

    document.addEventListener("keydown", (event) => {
        if (event.key === "Escape") {
            body.classList.remove("menu-open");
            menuButton && menuButton.setAttribute("aria-expanded", "false");
            closeModal();
        }
        if (event.key === "Tab") {
            trapModalFocus(event);
        }
    });

    const stage = document.querySelector(".background-stage");
    if (stage) {
        const slides = JSON.parse(stage.dataset.slides || "[]").filter(Boolean);
        const reduced = window.matchMedia("(prefers-reduced-motion: reduce)").matches;
        if (slides.length) {
            slides.forEach((src, index) => {
                const img = new Image();
                img.src = src;
                img.alt = "";
                img.decoding = "async";
                if (index === 0) {
                    img.className = "is-active";
                }
                stage.appendChild(img);
            });

            if (!reduced && slides.length > 1) {
                let index = 0;
                setInterval(() => {
                    const images = stage.querySelectorAll("img");
                    images[index].classList.remove("is-active");
                    index = (index + 1) % images.length;
                    images[index].classList.add("is-active");
                    const next = new Image();
                    next.src = slides[(index + 1) % slides.length];
                }, 6500);
            }
        }
    }

    let lastFocus = null;
    let currentGallery = [];
    let currentGalleryIndex = 0;

    document.addEventListener("click", (event) => {
        const trigger = event.target.closest("[data-modal]");
        if (trigger) {
            const data = JSON.parse(trigger.dataset.modal || "{}");
            lastFocus = trigger;
            openModal(data);
        }

        if (event.target.matches(".modal-backdrop")) {
            closeModal();
        }
        if (event.target.matches(".modal-close")) {
            closeModal();
        }
        const fullImageButton = event.target.closest("[data-full-image]");
        if (fullImageButton) {
            const image = fullImageButton.querySelector("img");
            const data = { title: image.alt || "Imagem", image: image.src, alt: image.alt || "" };
            lastFocus = fullImageButton;
            openModal(data);
        }
        if (event.target.matches("[data-gallery-prev]")) {
            showGalleryImage(currentGalleryIndex - 1);
        }
        if (event.target.matches("[data-gallery-next]")) {
            showGalleryImage(currentGalleryIndex + 1);
        }
    });

    function openModal(data) {
        closeModal(false);
        currentGallery = data.gallery || [];
        currentGalleryIndex = 0;
        const images = data.image ? [{ image: data.image, alt: data.alt || data.title || "" }, ...currentGallery] : currentGallery;
        currentGallery = images;

        const backdrop = document.createElement("div");
        backdrop.className = "modal-backdrop";
        backdrop.innerHTML = `
            <section class="modal-dialog" role="dialog" aria-modal="true" aria-label="${escapeHtml(data.title || "Detalhes")}">
                <button class="modal-close" type="button" aria-label="Fechar">X</button>
                <div class="modal-media"></div>
                <div class="modal-copy">
                    <h2>${escapeHtml(data.title || "")}</h2>
                    ${data.subtitle ? `<p class="muted">${escapeHtml(data.subtitle)}</p>` : ""}
                    ${data.city ? `<p>${escapeHtml(data.city)}</p>` : ""}
                    ${(data.meta || []).map((item) => `<p>${escapeHtml(item)}</p>`).join("")}
                    ${data.description ? paragraphs(data.description) : ""}
                    ${currentGallery.length > 1 ? `<div class="image-nav"><button type="button" data-gallery-prev>Anterior</button><button type="button" data-gallery-next>Proxima</button></div>` : ""}
                </div>
            </section>`;
        document.body.appendChild(backdrop);
        body.classList.add("modal-open");
        showGalleryImage(0);
        backdrop.querySelector(".modal-close").focus();
    }

    function showGalleryImage(index) {
        if (!currentGallery.length) {
            const media = document.querySelector(".modal-media");
            if (media) {
                media.innerHTML = "";
            }
            return;
        }
        currentGalleryIndex = (index + currentGallery.length) % currentGallery.length;
        const image = currentGallery[currentGalleryIndex];
        const media = document.querySelector(".modal-media");
        if (media) {
            media.innerHTML = `<button type="button" data-full-image><img src="${escapeAttr(image.image)}" alt="${escapeAttr(image.alt || "")}"></button>`;
        }
    }

    function closeModal(restoreFocus = true) {
        const existing = document.querySelector(".modal-backdrop");
        if (existing) {
            existing.remove();
        }
        body.classList.remove("modal-open");
        if (restoreFocus && lastFocus) {
            lastFocus.focus();
        }
    }

    function trapModalFocus(event) {
        const dialog = document.querySelector(".modal-dialog");
        if (!dialog) {
            return;
        }
        const focusable = dialog.querySelectorAll('a[href], button, input, textarea, select, [tabindex]:not([tabindex="-1"])');
        if (!focusable.length) {
            return;
        }
        const first = focusable[0];
        const last = focusable[focusable.length - 1];
        if (event.shiftKey && document.activeElement === first) {
            event.preventDefault();
            last.focus();
        } else if (!event.shiftKey && document.activeElement === last) {
            event.preventDefault();
            first.focus();
        }
    }

    function paragraphs(text) {
        return String(text).split(/\n{2,}/).filter(Boolean).map((part) => `<p>${escapeHtml(part).replace(/\n/g, "<br>")}</p>`).join("");
    }

    function escapeHtml(value) {
        return String(value).replace(/[&<>"']/g, (char) => ({ "&": "&amp;", "<": "&lt;", ">": "&gt;", '"': "&quot;", "'": "&#039;" }[char]));
    }

    function escapeAttr(value) {
        return escapeHtml(value);
    }

    document.querySelectorAll(".contact-form").forEach((form) => {
        form.addEventListener("submit", (event) => {
            event.preventDefault();
            const number = form.dataset.whatsapp;
            const note = form.querySelector(".form-note");
            if (!number) {
                note.textContent = "Configure o numero de WhatsApp no painel.";
                return;
            }
            const data = new FormData(form);
            const name = String(data.get("nome") || "").trim();
            const subject = String(data.get("assunto") || "").trim();
            const message = String(data.get("mensagem") || "").trim();
            if (!name || !message) {
                note.textContent = "Preencha nome e mensagem.";
                return;
            }
            const text = `Ola! Meu nome e ${name}.\n\nEstou entrando em contato atraves do seu site.${subject ? `\n\nAssunto: ${subject}` : ""}\n\n${message}`;
            window.open(`https://wa.me/${number}?text=${encodeURIComponent(text)}`, "_blank", "noopener,noreferrer");
            note.textContent = "Conversa aberta em uma nova aba.";
        });
    });
})();
