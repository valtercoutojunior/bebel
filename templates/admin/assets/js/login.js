/**
 * =========================================================
 * LOGIN
 * Bootstrap 5.3
 * Light / Dark Mode
 * ========================================================= */

"use strict";

/* =========================================================
   ELEMENTOS
   ========================================================= */

const html = document.documentElement;

const themeToggle = document.getElementById("themeToggle");

const themeIcon = document.getElementById("themeIcon");

const passwordToggle = document.getElementById("passwordToggle");

const passwordIcon = document.getElementById("passwordIcon");

const passwordInput = document.getElementById("senha");

/* =========================================================
   APLICA TEMA
   ========================================================= */

function applyTheme(theme) {
  /*
   * Aceita somente os temas suportados
   */
  if (theme !== "light" && theme !== "dark") {
    theme = "light";
  }

  /*
   * Atualiza o Bootstrap
   */
  html.setAttribute("data-bs-theme", theme);

  /*
   * Atualiza o ícone
   */
  if (themeIcon) {
    themeIcon.className =
      theme === "dark" ? "fa-regular fa-sun" : "fa-regular fa-moon";
  }

  /*
   * Atualiza acessibilidade
   */
  if (themeToggle) {
    const label = theme === "dark" ? "Ativar modo claro" : "Ativar modo escuro";

    themeToggle.setAttribute("aria-label", label);

    themeToggle.setAttribute("title", label);
  }
}

/* =========================================================
   OBTÉM TEMA INICIAL
   ========================================================= */

function getInitialTheme() {
  /*
   * Primeiro verifica o localStorage
   */
  const savedTheme = localStorage.getItem("admin-theme");

  if (savedTheme === "light" || savedTheme === "dark") {
    return savedTheme;
  }

  /*
   * Caso não exista preferência salva,
   * utiliza a preferência do sistema.
   */
  if (
    window.matchMedia &&
    window.matchMedia("(prefers-color-scheme: dark)").matches
  ) {
    return "dark";
  }

  return "light";
}

/* =========================================================
   INICIALIZA TEMA
   ========================================================= */

const initialTheme = getInitialTheme();

applyTheme(initialTheme);

/* =========================================================
   BOTÃO DE TEMA
   ========================================================= */

if (themeToggle) {
  themeToggle.addEventListener("click", function () {
    const currentTheme = html.getAttribute("data-bs-theme") || "light";

    const nextTheme = currentTheme === "dark" ? "light" : "dark";

    applyTheme(nextTheme);

    localStorage.setItem("admin-theme", nextTheme);
  });
}

/* =========================================================
   MOSTRAR / OCULTAR SENHA
   ========================================================= */

if (passwordToggle && passwordInput) {
  passwordToggle.addEventListener("click", function () {
    const isPassword = passwordInput.type === "password";

    /*
     * Altera o tipo do campo
     */
    passwordInput.type = isPassword ? "text" : "password";

    /*
     * Altera o ícone
     */
    if (passwordIcon) {
      passwordIcon.className = isPassword
        ? "fa-regular fa-eye-slash"
        : "fa-regular fa-eye";
    }

    /*
     * Atualiza acessibilidade
     */
    const label = isPassword ? "Ocultar senha" : "Mostrar senha";

    passwordToggle.setAttribute("aria-label", label);

    passwordToggle.setAttribute("title", label);

    /*
     * Devolve foco ao campo
     */
    passwordInput.focus();
  });
}

/* =========================================================
   ATUALIZAÇÃO AUTOMÁTICA
   QUANDO O SISTEMA MUDA DE TEMA
   ========================================================= */

if (window.matchMedia) {
  const mediaQuery = window.matchMedia("(prefers-color-scheme: dark)");

  mediaQuery.addEventListener("change", function (event) {
    /*
     * Se o usuário já escolheu manualmente,
     * não altera automaticamente.
     */
    if (localStorage.getItem("admin-theme")) {
      return;
    }

    applyTheme(event.matches ? "dark" : "light");
  });
}
