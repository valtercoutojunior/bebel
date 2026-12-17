/* ============================================================================
   SGE — Sistema de Gestão Escolar | admin.js
   ----------------------------------------------------------------------------
   JavaScript puro (ES6), sem dependências de frameworks.
   Organizado em módulos auto-contidos (IIFE / objetos) para facilitar a
   futura migração para componentes Laravel Blade / Vite.

   Módulos:
     - ThemeManager   : Light/Dark mode com persistência em LocalStorage
     - SidebarManager : Sidebar retrátil, dropdowns (accordion) e mobile
     - CounterAnimator: Animação dos KPIs (count-up on view)
     - ChartManager   : Gráficos Chart.js (re-tematizáveis)
     - ProgressBars   : Animação das barras de progresso
     - ClockModule    : Relógio/data em tempo real
     - FxManager      : Ripple, tilt 3D, cursor glow, toasts, reveal, etc.
   ========================================================================== */

"use strict";

/* ============================================================================
   THEME MANAGER — alterna e persiste o tema (Light/Dark)
   ========================================================================== */
const ThemeManager = (() => {
  const STORAGE_KEY = "admin-theme";
  const root = document.documentElement;

  /** Aplica o tema no elemento <html> e atualiza meta theme-color */
  function apply(theme) {
    root.setAttribute("data-theme", theme);
    root.setAttribute("data-bs-theme", theme);
    const meta = document.querySelector('meta[name="theme-color"]');
    if (meta) meta.setAttribute("content", theme === "dark" ? "#0b1120" : "#ffffff");
    // Notifica gráficos para re-renderizar com novas cores
    document.dispatchEvent(new CustomEvent("sge:themechange", { detail: { theme } }));
  }

  /** Lê preferência salva ou do sistema operacional */
  function getInitial() {
    const saved = localStorage.getItem(STORAGE_KEY);
    if (saved) return saved;
    return window.matchMedia("(prefers-color-scheme: dark)").matches ? "dark" : "light";
  }

  /** Alterna entre claro e escuro e persiste */
  function toggle() {
    const next = root.getAttribute("data-theme") === "dark" ? "light" : "dark";
    apply(next);
    localStorage.setItem(STORAGE_KEY, next);
  }

  /** Inicializa: aplica tema e liga o botão de alternância */
  function init() {
    apply(getInitial());
    const btn = document.getElementById("themeToggle");
    if (btn) btn.addEventListener("click", toggle);
  }

  return { init, toggle };
})();

/* ============================================================================
   SIDEBAR MANAGER — retração (desktop), off-canvas (mobile) e dropdowns
   ========================================================================== */
const SidebarManager = (() => {
  const STORAGE_KEY = "sge-sidebar-collapsed";
  const body = document.body;

  const sidebar = () => document.getElementById("sidebar");
  const overlay = () => document.getElementById("sidebarOverlay");

  const isMobile = () => window.matchMedia("(max-width: 991.98px)").matches;

  /** Alterna a sidebar — comportamento difere entre mobile e desktop */
  function toggle() {
    if (isMobile()) {
      sidebar().classList.toggle("show");
      overlay().classList.toggle("show");
    } else {
      body.classList.toggle("sge-sidebar-collapsed");
      // Persiste a preferência de recolhimento no desktop
      localStorage.setItem(STORAGE_KEY, body.classList.contains("sge-sidebar-collapsed"));
    }
  }

  /** Fecha a sidebar no mobile (ao clicar no overlay ou em um link) */
  function closeMobile() {
    sidebar().classList.remove("show");
    overlay().classList.remove("show");
  }

  /** Liga os dropdowns de submenu da sidebar — comportamento accordion */
  function initDropdowns() {
    document.querySelectorAll("[data-sge-toggle]").forEach((trigger) => {
      trigger.addEventListener("click", (e) => {
        e.preventDefault();
        const item = trigger.closest(".sge-nav-item");
        const wasOpen = item.classList.contains("open");

        // Se a sidebar estiver recolhida no desktop, expande primeiro
        if (body.classList.contains("sge-sidebar-collapsed") && !isMobile()) {
          body.classList.remove("sge-sidebar-collapsed");
          localStorage.setItem(STORAGE_KEY, "false");
        }

        // Fecha todos os outros dropdowns abertos (UX accordion - 1 aberto por vez)
        document.querySelectorAll(".sge-nav-item.open").forEach((openItem) => {
          if (openItem !== item) {
            openItem.classList.remove("open");
            // Atualiza aria-expanded e remove o estado ativo do trigger
            const openToggle = openItem.querySelector("[data-sge-toggle]");
            if (openToggle) {
              openToggle.setAttribute("aria-expanded", "false");
              openToggle.classList.remove("active");
            }
          }
        });

        // Alterna o item clicado
        item.classList.toggle("open", !wasOpen);
        trigger.setAttribute("aria-expanded", String(!wasOpen));
        // Dropdown aberto também fica ativo, igual aos links de menu simples
        trigger.classList.toggle("active", !wasOpen);
      });

      // Acessibilidade: estado inicial
      trigger.setAttribute("aria-expanded", "false");
      trigger.setAttribute("aria-haspopup", "true");
    });
  }

  /** Marca o link clicado como ativo (simulação de navegação SPA) */
  function initActiveLinks() {
    document.querySelectorAll(".sge-nav-link:not([data-sge-toggle])").forEach((link) => {
      link.addEventListener("click", (e) => {
        // Permite navegação real se houver href válido diferente de "#"
        const href = link.getAttribute("href");
        if (!href || href === "#") e.preventDefault();

        document.querySelectorAll(".sge-nav-link").forEach((l) => {
          l.classList.remove("active");
          // Ao clicar num item de submenu, mantém o dropdown pai aberto/ativo
          const parentItem = l.closest(".sge-nav-item");
          if (parentItem && parentItem.classList.contains("open")) {
            const parentToggle = parentItem.querySelector("[data-sge-toggle]");
            if (parentToggle) parentToggle.classList.add("active");
          }
        });
        link.classList.add("active");

        if (isMobile()) closeMobile();
      });
    });
  }

  /** Verifica se a URL atual pertence ao link do menu (index ou subpáginas). */
  function urlPertenceAoLink(current, base) {
    if (current === base) return true;
    if (current.startsWith(base + "/")) return true;
    // Trata a variação plural/singular (ex.: /admin/usuarios -> /admin/usuario/cadastrar)
    if (base.endsWith("s")) {
      const singular = base.slice(0, -1);
      if (current.startsWith(singular + "/")) return true;
    }
    return false;
  }

  /** Destaca o link ativo conforme a URL atual (páginas server-rendered) */
  function initActiveFromUrl() {
    const currentUrl = window.location.href.split(/[?#]/)[0];
    let matched = false;

    document.querySelectorAll(".sge-nav-link:not([data-sge-toggle])").forEach((link) => {
      const href = link.getAttribute("href");
      if (!href || href === "#") return;
      // Links externos / nova aba não participam do destaque
      if (link.getAttribute("target") === "_blank") return;

      if (!urlPertenceAoLink(currentUrl, link.href.split(/[?#]/)[0])) return;

      link.classList.add("active");
      matched = true;
      // Abre o submenu que contém o link ativo e marca o dropdown pai como ativo
      const item = link.closest(".sge-nav-item");
      if (item) {
        item.classList.add("open");
        const toggle = item.querySelector("[data-sge-toggle]");
        if (toggle) {
          toggle.setAttribute("aria-expanded", "true");
          toggle.classList.add("active");
        }
      }
    });

    // Se nenhum link bateu, expande o primeiro submenu com links (fallback)
    if (!matched) {
      const primeiro = document.querySelector(".sge-nav-item .sge-submenu");
      if (primeiro) {
        const item = primeiro.closest(".sge-nav-item");
        if (item) item.classList.add("open");
      }
    }
  }

  function init() {
    // Restaura estado recolhido salvo (apenas desktop)
    if (localStorage.getItem(STORAGE_KEY) === "true" && !isMobile()) {
      body.classList.add("sge-sidebar-collapsed");
    }

    const toggleBtn = document.getElementById("sidebarToggle");
    if (toggleBtn) toggleBtn.addEventListener("click", toggle);

    const ov = overlay();
    if (ov) ov.addEventListener("click", closeMobile);

    initDropdowns();
    initActiveLinks();
    initActiveFromUrl();

    // Fecha off-canvas ao redimensionar para desktop
    window.addEventListener("resize", () => {
      if (!isMobile()) closeMobile();
    });
  }

  return { init, toggle };
})();

/* ============================================================================
   COUNTER ANIMATOR — anima os KPIs (count-up) quando ficam visíveis
   ========================================================================== */
const CounterAnimator = (() => {
  /** Executa a contagem progressiva de 0 até o valor alvo */
  function animate(el) {
    const target = parseFloat(el.dataset.count);
    const decimals = parseInt(el.dataset.decimals || "0", 10);
    const prefix = el.dataset.prefix || "";
    const suffix = el.dataset.suffix || "";
    const duration = 1400;
    const startTime = performance.now();

    function tick(now) {
      const progress = Math.min((now - startTime) / duration, 1);
      // Easing easeOutExpo para desaceleração suave
      const eased = progress === 1 ? 1 : 1 - Math.pow(2, -10 * progress);
      const value = target * eased;
      el.textContent = prefix + value.toLocaleString("pt-BR", {
        minimumFractionDigits: decimals,
        maximumFractionDigits: decimals,
      }) + suffix;
      if (progress < 1) requestAnimationFrame(tick);
    }
    requestAnimationFrame(tick);
  }

  function init() {
    const counters = document.querySelectorAll("[data-count]");
    // IntersectionObserver dispara a animação só quando visível (performance)
    const observer = new IntersectionObserver((entries, obs) => {
      entries.forEach((entry) => {
        if (entry.isIntersecting) {
          animate(entry.target);
          obs.unobserve(entry.target);
        }
      });
    }, { threshold: 0.4 });

    counters.forEach((c) => observer.observe(c));
  }

  return { init };
})();

/* ============================================================================
   PROGRESS BARS — anima a largura ao entrar na viewport
   ========================================================================== */
const ProgressBars = (() => {
  function init() {
    const bars = document.querySelectorAll(".sge-progress-bar[data-value]");
    const observer = new IntersectionObserver((entries, obs) => {
      entries.forEach((entry) => {
        if (entry.isIntersecting) {
          entry.target.style.width = entry.target.dataset.value + "%";
          obs.unobserve(entry.target);
        }
      });
    }, { threshold: 0.3 });
    bars.forEach((b) => observer.observe(b));
  }
  return { init };
})();

/* ============================================================================
   CHART MANAGER — cria e re-tematiza os gráficos (Chart.js)
   ========================================================================== */
const ChartManager = (() => {
  let enrollmentChart = null;
  let performanceChart = null;
  let attendanceChart = null;

  /** Dados reais injetados pelo backend (window.BLOG_DASHBOARD) ou demo */
  const data = () => window.BLOG_DASHBOARD || {};

  /** Lê uma CSS Variable do tema atual (cores dinâmicas) */
  const cssVar = (name) => getComputedStyle(document.documentElement).getPropertyValue(name).trim();

  /** Define cores de grid e texto conforme o tema vigente */
  function palette() {
    const dark = document.documentElement.getAttribute("data-theme") === "dark";
    return {
      grid: dark ? "rgba(148,163,184,0.12)" : "rgba(15,23,42,0.06)",
      ticks: dark ? "#94a3b8" : "#64748b",
      primary: "#4f46e5",
      success: "#10b981",
      info: "#0ea5e9",
      warning: "#f59e0b",
      danger: "#ef4444",
    };
  }

  /** Cria gradiente vertical para área dos gráficos */
  function gradient(ctx, color) {
    const g = ctx.createLinearGradient(0, 0, 0, 300);
    g.addColorStop(0, color + "55");
    g.addColorStop(1, color + "00");
    return g;
  }

  /** 1) Gráfico de linha — Publicações ao longo dos últimos 12 meses */
  function buildEnrollment() {
    const el = document.getElementById("chartEnrollment");
    if (!el) return;
    const ctx = el.getContext("2d");
    const p = palette();
    const d = data();

    const labels = (d.postsPorMes && d.postsPorMes.labels) || ["Jan", "Fev", "Mar", "Abr", "Mai", "Jun", "Jul", "Ago", "Set", "Out", "Nov", "Dez"];
    const publicados = (d.postsPorMes && d.postsPorMes.publicados) || [12, 15, 18, 14, 20, 22, 19, 24, 21, 26, 18, 30];

    enrollmentChart = new Chart(ctx, {
      type: "line",
      data: {
        labels,
        datasets: [
          {
            label: "Publicações",
            data: publicados,
            borderColor: p.primary,
            backgroundColor: gradient(ctx, p.primary),
            fill: true, tension: 0.4, borderWidth: 3,
            pointBackgroundColor: p.primary, pointRadius: 0, pointHoverRadius: 6,
          },
        ],
      },
      options: baseOptions(p, true),
    });
  }

  /** 2) Gráfico de barras — Posts por categoria */
  function buildPerformance() {
    const el = document.getElementById("chartPerformance");
    if (!el) return;
    const p = palette();
    const d = data();

    const labels = (d.postsPorCategoria && d.postsPorCategoria.labels) || ["Tecnologia", "Design", "Negócios", "Saúde", "Educação", "Esportes"];
    const valores = (d.postsPorCategoria && d.postsPorCategoria.valores) || [14, 9, 12, 8, 11, 6];
    const cores = [p.primary, p.success, p.info, p.warning, p.danger, "#7c3aed"];

    performanceChart = new Chart(el.getContext("2d"), {
      type: "bar",
      data: {
        labels,
        datasets: [{
          label: "Posts",
          data: valores,
          backgroundColor: cores.slice(0, valores.length),
          borderRadius: 8, borderSkipped: false, maxBarThickness: 38,
        }],
      },
      options: baseOptions(p, false),
    });
  }

  /** 3) Gráfico doughnut — Posts por status */
  function buildAttendance() {
    const el = document.getElementById("chartAttendance");
    if (!el) return;
    const p = palette();
    const d = data();

    const labels = (d.postsPorStatus && d.postsPorStatus.labels) || ["Publicados", "Rascunhos", "Em revisão"];
    const valores = (d.postsPorStatus && d.postsPorStatus.valores) || [52, 24, 11];
    const cores = [p.success, p.warning, p.info, p.primary, p.danger, "#7c3aed"];

    attendanceChart = new Chart(el.getContext("2d"), {
      type: "doughnut",
      data: {
        labels,
        datasets: [{
          data: valores,
          backgroundColor: cores.slice(0, valores.length),
          borderWidth: 0, hoverOffset: 8,
        }],
      },
      options: {
        responsive: true,
        maintainAspectRatio: false,
        cutout: "68%",
        plugins: {
          legend: {
            position: "bottom",
            labels: { color: p.ticks, usePointStyle: true, pointStyle: "circle", padding: 16, font: { size: 12 } },
          },
          tooltip: tooltipStyle(),
        },
      },
    });
  }

  /** Opções base reutilizáveis (linha/barra) */
  function baseOptions(p, area, maxY) {
    return {
      responsive: true,
      maintainAspectRatio: false,
      interaction: { intersect: false, mode: "index" },
      plugins: {
        legend: {
          display: area,
          position: "top",
          align: "end",
          labels: { color: p.ticks, usePointStyle: true, pointStyle: "circle", padding: 16, font: { size: 12 } },
        },
        tooltip: tooltipStyle(),
      },
      scales: {
        x: { grid: { display: false }, ticks: { color: p.ticks, font: { size: 11 } }, border: { display: false } },
        y: {
          beginAtZero: true, max: maxY,
          grid: { color: p.grid }, ticks: { color: p.ticks, font: { size: 11 } }, border: { display: false },
        },
      },
    };
  }

  /** Estilo unificado de tooltip */
  function tooltipStyle() {
    const dark = document.documentElement.getAttribute("data-theme") === "dark";
    return {
      backgroundColor: dark ? "#1a2236" : "#0f172a",
      titleColor: "#fff", bodyColor: "#e2e8f0",
      padding: 12, cornerRadius: 10, displayColors: true, usePointStyle: true,
      boxPadding: 6,
    };
  }

  /** Destroi e recria todos os gráficos (usado ao trocar de tema) */
  function rebuild() {
    [enrollmentChart, performanceChart, attendanceChart].forEach((c) => c && c.destroy());
    buildEnrollment();
    buildPerformance();
    buildAttendance();
  }

  function init() {
    if (typeof Chart === "undefined") return; // Chart.js não carregado
    // Padrões globais do Chart.js
    Chart.defaults.font.family = "'Inter', system-ui, sans-serif";
    rebuild();
    // Re-renderiza ao alternar tema para acompanhar as cores
    document.addEventListener("sge:themechange", rebuild);
  }

  return { init };
})();

/* ============================================================================
   CLOCK MODULE — relógio/data em tempo real na topbar (widget de exemplo)
   ========================================================================== */
const ClockModule = (() => {
  function init() {
    const el = document.getElementById("liveClock");
    if (!el) return;
    const update = () => {
      const now = new Date();
      const data = now.toLocaleDateString("pt-BR", { weekday: "long", day: "2-digit", month: "long" });
      const hora = now.toLocaleTimeString("pt-BR", { hour: "2-digit", minute: "2-digit" });
      el.textContent = `${data.charAt(0).toUpperCase() + data.slice(1)} • ${hora}`;
    };
    update();
    setInterval(update, 1000 * 30);
  }
  return { init };
})();

const TopbarLiveModule = (() => {
  const INTERVALO = 15000;
  const TIPOS = ["primary", "info", "success", "warning", "danger"];

  function configuracao() {
    return window.BLOG_TOPBAR || {};
  }

  function escapar(valor) {
    return String(valor ?? "").replace(/[&<>"']/g, function (caractere) {
      return { "&": "&amp;", "<": "&lt;", ">": "&gt;", '"': "&quot;", "'": "&#039;" }[caractere];
    });
  }

  function tipoValido(tipo) {
    return TIPOS.indexOf(tipo) !== -1 ? tipo : "primary";
  }

  function atualizarBadge(id, total) {
    const el = document.getElementById(id);
    if (!el) return;
    const valor = Number(total || 0);
    el.textContent = valor > 99 ? "99+" : String(valor);
    el.classList.toggle("d-none", valor <= 0);
  }

  function listaVazia(texto) {
    return '<div class="sge-notif sge-notif-lista-vazia"><div class="sge-notif-body"><p class="text-muted mb-0">' + escapar(texto) + "</p></div></div>";
  }

  function buscar(url) {
    if (!url) return Promise.resolve(null);
    return fetch(url, {
      credentials: "same-origin",
      headers: { "X-Requested-With": "XMLHttpRequest" }
    })
      .then((resposta) => (resposta.ok ? resposta.json() : null))
      .catch(() => null);
  }

  function enviar(url) {
    if (!url) return Promise.resolve(null);
    const cfg = configuracao();
    return fetch(url, {
      method: "POST",
      credentials: "same-origin",
      headers: {
        "Content-Type": "application/x-www-form-urlencoded;charset=UTF-8",
        "X-CSRF-TOKEN": cfg.csrf || "",
        "X-Requested-With": "XMLHttpRequest"
      },
      body: new URLSearchParams({})
    })
      .then((resposta) => (resposta.ok ? resposta.json() : null))
      .catch(() => null);
  }

  function renderizarMensagens(dados) {
    atualizarBadge("mensagensBadge", dados.total);
    const lista = document.getElementById("mensagensLista");
    if (!lista) return;

    const itens = dados.itens || [];
    if (!itens.length) {
      lista.innerHTML = listaVazia("Nenhuma mensagem não lida.");
      return;
    }

    lista.innerHTML = itens.map((item) => {
      const iniciais = String(item.nome || "?").trim().slice(0, 2).toUpperCase();
      return '<a class="sge-notif" href="' + escapar(item.url || "#") + '">' +
        '<div class="sge-mini-avatar" style="background:#4f46e5;">' + escapar(iniciais) + "</div>" +
        '<div class="sge-notif-body"><p>' + escapar(item.assunto) + "</p><small>" + escapar(item.tempo) + "</small></div>" +
        "</a>";
    }).join("");
  }

  function renderizarNotificacoes(dados) {
    atualizarBadge("notificacoesBadge", dados.total);
    const lista = document.getElementById("notificacoesLista");
    if (!lista) return;

    const itens = dados.itens || [];
    if (!itens.length) {
      lista.innerHTML = listaVazia("Nenhuma notificação pendente.");
      return;
    }

    lista.innerHTML = itens.map((item) => {
      const tipo = tipoValido(item.tipo);
      const icone = item.icone || "bi bi-bell-fill";
      const destaque = item.lido ? "" : " sge-notif-nao-lida";
      return '<a class="sge-notif' + destaque + '" href="' + escapar(item.url || "#") + '" data-notificacao-id="' + escapar(item.id) + '">' +
        '<div class="sge-notif-icon sge-soft-' + tipo + '"><i class="' + escapar(icone) + '"></i></div>' +
        '<div class="sge-notif-body"><p>' + escapar(item.titulo) + "</p><small>" + escapar(item.tempo) + "</small></div>" +
        "</a>";
    }).join("");
  }

  function atualizar() {
    const cfg = configuracao();
    Promise.all([buscar(cfg.mensagensUrl), buscar(cfg.notificacoesUrl)]).then((respostas) => {
      if (respostas[0]) renderizarMensagens(respostas[0]);
      if (respostas[1]) renderizarNotificacoes(respostas[1]);
    });
  }

  function init() {
    if (!document.getElementById("mensagensBadge") && !document.getElementById("notificacoesBadge")) return;

    atualizar();
    setInterval(atualizar, INTERVALO);

    document.addEventListener("click", (evento) => {
      const botao = evento.target.closest("#mensagensMarcarTodas, #notificacoesMarcarTodas");
      if (!botao) return;
      evento.preventDefault();
      const cfg = configuracao();
      const url = botao.id === "mensagensMarcarTodas" ? cfg.marcarMensagensUrl : cfg.marcarNotificacoesUrl;
      enviar(url).then((dados) => {
        if (dados && dados.sucesso) atualizar();
      });
    });

    document.addEventListener("click", (evento) => {
      const link = evento.target.closest("[data-notificacao-id]");
      if (!link) return;
      const cfg = configuracao();
      if (!cfg.marcarNotificacaoUrl) return;
      evento.preventDefault();
      const destino = link.getAttribute("href");
      enviar(cfg.marcarNotificacaoUrl + encodeURIComponent(link.dataset.notificacaoId)).then(() => {
        if (destino && destino !== "#") {
          window.location.href = destino;
        } else {
          atualizar();
        }
      });
    });
  }

  return { init, atualizar };
})();

/* ============================================================================
   FX MANAGER — efeitos premium: ripple, tilt 3D, cursor glow, toasts,
   reveal-on-scroll, micro-interações.
   ========================================================================== */
const FxManager = (() => {
  function initRipple() {
    document.addEventListener("click", (e) => {
      const btn = e.target.closest(".btn, .sge-icon-btn, .sge-nav-link, .dropdown-item");
      if (!btn) return;
      const rect = btn.getBoundingClientRect();
      const ink = document.createElement("span");
      ink.className = "sge-ripple-ink";
      const size = Math.max(rect.width, rect.height) * 1.1;
      ink.style.width = ink.style.height = size + "px";
      ink.style.left = e.clientX - rect.left - size / 2 + "px";
      ink.style.top = e.clientY - rect.top - size / 2 + "px";
      btn.style.position = btn.style.position || "relative";
      btn.style.overflow = "hidden";
      btn.appendChild(ink);
      ink.addEventListener("animationend", () => ink.remove());
    });
  }

  function initTilt() {
    if (window.matchMedia("(prefers-reduced-motion: reduce)").matches) return;
    const maxTilt = 5;
    document.querySelectorAll(".sge-kpi").forEach(card => {
      card.addEventListener("mousemove", (e) => {
        const r = card.getBoundingClientRect();
        const x = (e.clientX - r.left) / r.width - 0.5;
        const y = (e.clientY - r.top) / r.height - 0.5;
        card.style.transform = `translateY(-4px) rotateY(${x * maxTilt}deg) rotateX(${ -y * maxTilt}deg)`;
      });
      card.addEventListener("mouseleave", () => {
        card.style.transform = "";
      });
    });
  }

  function initCursorGlow() {
    if (window.matchMedia("(max-width: 991.98px)").matches || window.matchMedia("(prefers-reduced-motion: reduce)").matches) return;
    const glow = document.createElement("div");
    glow.className = "sge-cursor-glow";
    document.body.appendChild(glow);
    let tx = 0, ty = 0, cx = 0, cy = 0;
    window.addEventListener("mousemove", (e) => { tx = e.clientX; ty = e.clientY; });
    (function follow() {
      cx += (tx - cx) * 0.12;
      cy += (ty - cy) * 0.12;
      glow.style.left = cx + "px";
      glow.style.top = cy + "px";
      requestAnimationFrame(follow);
    })();
  }

  function initReveal() {
    const targets = document.querySelectorAll(".sge-card:not(.sge-animate), .sge-table");
    targets.forEach(el => el.classList.add("sge-reveal"));
    const io = new IntersectionObserver((entries) => {
      entries.forEach(entry => {
        if (entry.isIntersecting) {
          entry.target.classList.add("is-visible");
          io.unobserve(entry.target);
        }
      });
    }, { threshold: .15 });
    targets.forEach(el => io.observe(el));
  }

  // Toasts simples (usa quando clicar em ações "não implementadas")
  function toast(message, icon = "bi-info-circle", tone = "var(--sge-primary)") {
    let wrap = document.querySelector(".sge-toasts");
    if (!wrap) { wrap = document.createElement("div"); wrap.className = "sge-toasts"; document.body.appendChild(wrap); }
    const t = document.createElement("div");
    t.className = "sge-toast";
    t.innerHTML = `<i class="bi ${icon}" style="color:${tone}"></i><span>${message}</span>`;
    wrap.appendChild(t);
    setTimeout(() => { t.style.opacity = "0"; t.style.transform = "translateX(12px)"; setTimeout(() => t.remove(), 260); }, 2600);
  }

  // Page transition suave ao trocar de tema
  function initPageTransition() {
    const overlay = document.createElement("div");
    overlay.className = "sge-page-transition";
    document.body.appendChild(overlay);
    document.addEventListener("sge:themechange", () => {
      overlay.classList.add("is-active");
      setTimeout(() => overlay.classList.remove("is-active"), 180);
    });
  }

  function init() {
    initRipple();
    initTilt();
    initCursorGlow();
    initReveal();
    initPageTransition();
  }

  return { init, toast };
})();

/* ============================================================================
   BOOTSTRAP DA APLICAÇÃO — inicializa todos os módulos no DOM pronto
   ========================================================================== */
document.addEventListener("DOMContentLoaded", () => {
  ThemeManager.init();
  SidebarManager.init();
  CounterAnimator.init();
  ProgressBars.init();
  ChartManager.init();
  ClockModule.init();
  TopbarLiveModule.init();
  FxManager.init();

  // Inicializa tooltips do Bootstrap, se disponível
  if (window.bootstrap) {
    document.querySelectorAll('[data-bs-toggle="tooltip"]').forEach((el) => new bootstrap.Tooltip(el));
  }
});
