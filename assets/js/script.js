document.querySelectorAll(".password-toggle").forEach(function (button) {
    button.addEventListener("click", function () {
        const input = document.getElementById(button.dataset.target);

        if (!input) {
            return;
        }

        if (input.type === "password") {
            input.type = "text";
            button.textContent = "Hide";
        } else {
            input.type = "password";
            button.textContent = "Show";
        }
    });
});

document.querySelectorAll("[data-allowed]").forEach(function (input) {
    input.addEventListener("input", function () {
        let value = input.value;

        if (input.dataset.allowed === "student-id") {
            value = value.replace(/[^0-9-]/g, "");
            input.value = value.slice(0, 7);
        }

        if (input.dataset.allowed === "birthday") {
            value = value.replace(/[^0-9/]/g, "");
            input.value = value.slice(0, 10);
        }
    });
});

document.querySelectorAll("[data-confirm]").forEach(function (element) {
    element.addEventListener("click", function (event) {
        const message = element.dataset.confirm || "Are you sure?";

        if (!confirm(message)) {
            event.preventDefault();
        }
    });
});

document.querySelectorAll("form[data-confirm]").forEach(function (form) {
    form.addEventListener("submit", function (event) {
        const message = form.dataset.confirm || "Are you sure?";

        if (!confirm(message)) {
            event.preventDefault();
        }
    });
});

document.querySelectorAll("form[data-validate]").forEach(function (form) {
    form.addEventListener("submit", function (event) {
        if (!form.checkValidity()) {
            event.preventDefault();
            form.reportValidity();
        }
    });
});

document.querySelectorAll("[data-filter]").forEach(function (input) {
    input.addEventListener("input", function () {
        const target = document.getElementById(input.dataset.filter);

        if (!target) {
            return;
        }

        const searchValue = input.value.toLowerCase();
        const items = target.querySelectorAll("[data-filter-item]");

        items.forEach(function (item) {
            const text = item.textContent.toLowerCase();
            item.style.display = text.includes(searchValue) ? "" : "none";
        });
    });
});

document.querySelectorAll("[data-change-display]").forEach(function (select) {
    select.addEventListener("change", function () {
        const target = document.getElementById(select.dataset.changeDisplay);

        if (!target) {
            return;
        }

        const selectedOption = select.options[select.selectedIndex];
        target.textContent = selectedOption.dataset.description || "";
    });
});

document.querySelectorAll("[data-help]").forEach(function (element) {
    let helpBox;

    element.addEventListener("mouseover", function () {
        if (helpBox) {
            return;
        }

        helpBox = document.createElement("span");
        helpBox.className = "context-help";
        helpBox.textContent = element.dataset.help;
        element.appendChild(helpBox);
    });

    element.addEventListener("mouseout", function () {
        if (helpBox) {
            helpBox.remove();
            helpBox = null;
        }
    });
});