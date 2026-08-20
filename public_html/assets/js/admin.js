document.addEventListener("submit", (event) => {
    const form = event.target;
    if (form.matches("[data-confirm]")) {
        const message = form.getAttribute("data-confirm") || "Confirmar acao?";
        if (!window.confirm(message)) {
            event.preventDefault();
        }
    }
});
