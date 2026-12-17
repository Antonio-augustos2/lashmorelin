(() => {
  const bootstrap = window.__HELENA_BOOTSTRAP__ || {
    services: [],
    helenaWhatsapp: "5514999999999",
    studioAddress: "Rua Manoel Vieira Júnior, 922 - Jardim Europa, Ourinhos - SP",
    today: new Date().toISOString().slice(0, 10),
    dbReady: true,
    depositPercent: 20,
  };

  const depositRate = (Number(bootstrap.depositPercent) || 20) / 100;

  const state = {
    services: Array.isArray(bootstrap.services) ? bootstrap.services : [],
    selectedServiceIds: new Set(),
    currentStep: 1,
    calYear: Number(bootstrap.today.slice(0, 4)),
    calMonth: Number(bootstrap.today.slice(5, 7)) - 1,
    blockedDates: {},
    selectedDate: null,
    selectedTime: null,
    availability: null,
    pollTimer: null,
    pixPollTimer: null,
    pixCountdownTimer: null,
    activePixBooking: null,
    confirmedBooking: null,
    appliedCoupon: null,
    pendingIdempotencyKey: null,
  };

  const monthNames = [
    "Janeiro", "Fevereiro", "Março", "Abril", "Maio", "Junho",
    "Julho", "Agosto", "Setembro", "Outubro", "Novembro", "Dezembro",
  ];

  function formatCurrency(value) {
    return Number(value || 0).toLocaleString("pt-BR", {
      style: "currency",
      currency: "BRL",
    });
  }

  function formatDuration(minutes) {
    const h = Math.floor(minutes / 60);
    const m = minutes % 60;
    if (h > 0 && m > 0) return `${h}h ${m}min`;
    if (h > 0) return `${h}h`;
    return `${m} min`;
  }

  function formatDateBr(isoDate) {
    if (!isoDate) return "";
    const [y, m, d] = isoDate.split("-");
    return `${d}/${m}/${y}`;
  }

  function formatLongDateBr(isoDate) {
    if (!isoDate) return "";
    const [y, m, d] = isoDate.split("-").map(Number);
    const dt = new Date(y, m - 1, d);
    return dt.toLocaleDateString("pt-BR", {
      weekday: "long",
      day: "2-digit",
      month: "long",
      year: "numeric",
    });
  }

  function addMinutesToTime(hhmm, addMins) {
    const [h, m] = hhmm.split(":").map(Number);
    const total = h * 60 + m + addMins;
    const nh = String(Math.floor(total / 60)).padStart(2, "0");
    const nm = String(total % 60).padStart(2, "0");
    return `${nh}:${nm}`;
  }

  function escapeHtml(str) {
    return String(str || "")
      .replace(/&/g, "&amp;")
      .replace(/</g, "&lt;")
      .replace(/>/g, "&gt;")
      .replace(/"/g, "&quot;")
      .replace(/'/g, "&#039;");
  }

  function getSelectedServices() {
    return state.services.filter((s) => state.selectedServiceIds.has(s.id));
  }

  function getTotals() {
    const chosen = getSelectedServices();
    return chosen.reduce(
      (acc, item) => {
        acc.duration += Number(item.duration_minutes);
        acc.price += Number(item.price);
        return acc;
      },
      { duration: 0, price: 0 }
    );
  }

  function calculateDepositBreakdown(totalPrice) {
    const totalCents = Math.max(0, Math.round(Number(totalPrice || 0) * 100));
    const depositCents = Math.round(totalCents * depositRate);
    const remainingCents = totalCents - depositCents;

    return {
      totalPrice: totalCents / 100,
      depositAmount: depositCents / 100,
      remainingAmount: remainingCents / 100,
    };
  }

  function showAlert(message, type = "error") {
    const el = document.getElementById("booking-alert");
    if (!el) return;
    if (!message) {
      el.hidden = true;
      el.textContent = "";
      el.className = "booking-alert";
      return;
    }
    el.hidden = false;
    el.textContent = message;
    el.className = `booking-alert is-${type}`;
  }

  function initHeaderAndReveal() {
    const header = document.getElementById("site-header");
    const navToggle = document.getElementById("nav-toggle");
    const navMenu = document.getElementById("nav-menu");

    window.addEventListener("scroll", () => {
      if (header) header.classList.toggle("is-scrolled", window.scrollY > 12);
    }, { passive: true });

    if (navToggle && navMenu) {
      navToggle.addEventListener("click", () => {
        const open = navMenu.classList.toggle("is-open");
        navToggle.setAttribute("aria-expanded", String(open));
      });

      navMenu.querySelectorAll("a").forEach((link) => {
        link.addEventListener("click", () => {
          navMenu.classList.remove("is-open");
          navToggle.setAttribute("aria-expanded", "false");
        });
      });
    }

    // Banner sazonal com cupom pré-preenchido
    document.querySelectorAll("[data-prefill-coupon]").forEach((el) => {
      el.addEventListener("click", () => {
        const code = el.dataset.prefillCoupon;
        const input = document.getElementById("coupon-code-input");
        if (input && code) {
          input.value = code;
        }
      });
    });

    const revealEls = document.querySelectorAll(".reveal");
    if ("IntersectionObserver" in window) {
      const observer = new IntersectionObserver(
        (entries) => {
          entries.forEach((entry) => {
            if (entry.isIntersecting) {
              entry.target.classList.add("is-visible");
              observer.unobserve(entry.target);
            }
          });
        },
        { threshold: 0.1 }
      );
      revealEls.forEach((el) => observer.observe(el));
    } else {
      revealEls.forEach((el) => el.classList.add("is-visible"));
    }
  }

  function initCatalog() {
    const tabs = document.querySelectorAll("#servicos .tab-pill");
    const cards = document.querySelectorAll(".service-card");

    tabs.forEach((tab) => {
      tab.addEventListener("click", () => {
        const category = tab.dataset.category;
        tabs.forEach((t) => {
          t.classList.remove("is-active");
          t.setAttribute("aria-selected", "false");
        });
        tab.classList.add("is-active");
        tab.setAttribute("aria-selected", "true");

        cards.forEach((card) => {
          const matches = category === "all" || card.dataset.category === category;
          card.hidden = !matches;
        });
      });
    });

    document.querySelectorAll(".js-book-service").forEach((btn) => {
      btn.addEventListener("click", () => {
        const serviceId = Number(btn.dataset.serviceId);
        if (!serviceId) return;

        state.selectedServiceIds.add(serviceId);
        state.selectedTime = null;
        state.appliedCoupon = null;
        renderServicePickers();
        updateSummaryUI();
        goToStep(1);

        document.getElementById("agendamento")?.scrollIntoView({ behavior: "smooth", block: "start" });
      });
    });
  }

  // Galeria 3D Flip + Lightbox Separado
  function initGallery() {
    const tabs = document.querySelectorAll(".js-gallery-tab");
    const cards = Array.from(document.querySelectorAll(".gallery-flip-card"));
    const lightbox = document.getElementById("gallery-lightbox");
    const lbImg = document.getElementById("lightbox-img");
    const lbTitle = document.getElementById("lightbox-title");
    const lbCat = document.getElementById("lightbox-category");
    const lbPrev = document.getElementById("lightbox-prev");
    const lbNext = document.getElementById("lightbox-next");
    const lbBookCta = document.getElementById("lightbox-book-cta");

    if (!cards.length) return;

    let visibleCards = cards.slice();
    let currentIndex = 0;
    let lastTriggerEl = null;

    tabs.forEach((tab) => {
      tab.addEventListener("click", () => {
        const cat = tab.dataset.galleryCat;
        tabs.forEach((t) => {
          t.classList.remove("is-active");
          t.setAttribute("aria-selected", "false");
        });
        tab.classList.add("is-active");
        tab.setAttribute("aria-selected", "true");

        cards.forEach((card) => {
          const match = cat === "all" || card.dataset.galleryCat === cat;
          card.hidden = !match;
          if (!match) setCardFlipped(card, false);
        });
        visibleCards = cards.filter((c) => !c.hidden);
      });
    });

    function setCardFlipped(card, flipped) {
      card.classList.toggle("is-flipped", flipped);
      const front = card.querySelector(".gallery-face-front");
      const back = card.querySelector(".gallery-face-back");
      const flipBtn = card.querySelector(".js-flip-card");
      if (front) front.setAttribute("aria-hidden", String(flipped));
      if (back) back.setAttribute("aria-hidden", String(!flipped));
      if (flipBtn) flipBtn.setAttribute("aria-expanded", String(flipped));
    }

    cards.forEach((card) => {
      const flipBtn = card.querySelector(".js-flip-card");
      const flipBackBtn = card.querySelector(".js-flip-back");
      const openLbBtn = card.querySelector(".js-open-lightbox");

      flipBtn?.addEventListener("click", () => {
        setCardFlipped(card, true);
        flipBackBtn?.focus();
      });

      flipBackBtn?.addEventListener("click", () => {
        setCardFlipped(card, false);
        flipBtn?.focus();
      });

      openLbBtn?.addEventListener("click", () => {
        lastTriggerEl = openLbBtn;
        openLightbox(card);
      });
    });

    function showSlide(idx) {
      if (!visibleCards.length || !lightbox || !lbImg) return;
      currentIndex = (idx + visibleCards.length) % visibleCards.length;
      const card = visibleCards[currentIndex];
      lbImg.src = card.dataset.gallerySrc || "";
      lbImg.alt = card.dataset.galleryAlt || "";
      if (lbTitle) lbTitle.textContent = card.dataset.galleryTitle || "";
      if (lbCat) lbCat.textContent = card.dataset.galleryCat || "";
    }

    function openLightbox(card) {
      if (!lightbox) return;
      visibleCards = cards.filter((c) => !c.hidden);
      const idx = visibleCards.indexOf(card);
      showSlide(idx >= 0 ? idx : 0);
      lightbox.hidden = false;
      document.body.style.overflow = "hidden";
      lightbox.querySelector(".lightbox-close")?.focus();
    }

    function closeLightbox() {
      if (!lightbox) return;
      lightbox.hidden = true;
      document.body.style.overflow = "";
      lastTriggerEl?.focus();
    }

    document.querySelectorAll("[data-lightbox-close]").forEach((el) => {
      el.addEventListener("click", closeLightbox);
    });

    lbPrev?.addEventListener("click", () => showSlide(currentIndex - 1));
    lbNext?.addEventListener("click", () => showSlide(currentIndex + 1));
    lbBookCta?.addEventListener("click", closeLightbox);

    document.addEventListener("keydown", (e) => {
      if (!lightbox || lightbox.hidden) return;
      if (e.key === "Escape") closeLightbox();
      if (e.key === "ArrowLeft") showSlide(currentIndex - 1);
      if (e.key === "ArrowRight") showSlide(currentIndex + 1);
    });
  }

  // Etapa 1: Serviços
  function renderServicePickers() {
    const container = document.getElementById("booking-services-list");
    if (!container) return;

    if (!state.services.length) {
      container.innerHTML = `<p class="slots-empty-box">Nenhum serviço disponível no momento.</p>`;
      return;
    }

    container.innerHTML = state.services
      .map((srv) => {
        const isSelected = state.selectedServiceIds.has(srv.id);
        return `
          <button
            type="button"
            class="picker-item ${isSelected ? "is-selected" : ""}"
            data-picker-id="${srv.id}"
            aria-pressed="${isSelected}"
          >
            <div>
              <span class="picker-item-title">${escapeHtml(srv.name)}</span>
              <span class="picker-item-meta">${escapeHtml(srv.category)} • ${formatDuration(srv.duration_minutes)}</span>
            </div>
            <div class="picker-item-right">
              <strong>${formatCurrency(srv.price)}</strong>
              <span class="picker-check" aria-hidden="true">✓</span>
            </div>
          </button>
        `;
      })
      .join("");

    container.querySelectorAll(".picker-item").forEach((btn) => {
      btn.addEventListener("click", () => {
        const id = Number(btn.dataset.pickerId);
        if (state.selectedServiceIds.has(id)) {
          state.selectedServiceIds.delete(id);
        } else {
          state.selectedServiceIds.add(id);
        }
        state.selectedTime = null;
        state.appliedCoupon = null;
        renderServicePickers();
        updateSummaryUI();
      });
    });

    document.querySelectorAll(".service-card").forEach((card) => {
      const id = Number(card.dataset.serviceId);
      const picked = state.selectedServiceIds.has(id);
      card.classList.toggle("is-picked", picked);
      const cta = card.querySelector(".js-book-service");
      if (cta) {
        cta.textContent = picked ? "Selecionado ✓ (ver agenda)" : "Agendar este serviço";
      }
    });
  }

  function updateSummaryUI() {
    const chosen = getSelectedServices();
    const totals = getTotals();

    const counter = document.getElementById("step1-counter");
    const durationEl = document.getElementById("summary-duration");
    const priceEl = document.getElementById("summary-price");
    const toStep2 = document.getElementById("btn-to-step-2");
    const step2Chip = document.getElementById("step2-summary-chip");

    if (counter) {
      counter.textContent =
        chosen.length === 1 ? "1 serviço selecionado" : `${chosen.length} serviços selecionados`;
    }
    if (durationEl) durationEl.textContent = totals.duration ? formatDuration(totals.duration) : "0 min";
    if (priceEl) priceEl.textContent = formatCurrency(totals.price);
    if (toStep2) toStep2.disabled = chosen.length === 0;
    if (step2Chip) {
      step2Chip.textContent = chosen.length
        ? `${chosen.length} serviço(s) • ${formatDuration(totals.duration)} • ${formatCurrency(totals.price)}`
        : "";
    }

    const effectiveTotal = state.appliedCoupon
      ? Number(state.appliedCoupon.total_price)
      : totals.price;
    const calculatedBreakdown = calculateDepositBreakdown(effectiveTotal);
    const depositAmount = state.appliedCoupon && state.appliedCoupon.deposit_amount !== undefined
      ? Number(state.appliedCoupon.deposit_amount)
      : calculatedBreakdown.depositAmount;
    const remainingAmount = state.appliedCoupon && state.appliedCoupon.remaining_amount !== undefined
      ? Number(state.appliedCoupon.remaining_amount)
      : calculatedBreakdown.remainingAmount;

    const formDepositHighlight = document.getElementById("form-deposit-highlight");
    const formRemainingHighlight = document.getElementById("form-remaining-highlight");
    if (formDepositHighlight) formDepositHighlight.textContent = formatCurrency(depositAmount);
    if (formRemainingHighlight) formRemainingHighlight.textContent = formatCurrency(remainingAmount);

    syncStepperHeader();
  }

  function syncStepperHeader() {
    const hasServices = state.selectedServiceIds.size > 0;
    const hasDate = Boolean(state.selectedDate);
    const hasTime = Boolean(state.selectedTime);

    document.querySelectorAll(".step-item").forEach((btn) => {
      const step = Number(btn.dataset.step);
      btn.classList.toggle("is-active", step === state.currentStep);
      btn.classList.toggle("is-done", step < state.currentStep && !state.confirmedBooking);

      if (state.confirmedBooking) {
        btn.disabled = true;
        return;
      }

      if (step === 1) btn.disabled = false;
      if (step === 2) btn.disabled = !hasServices;
      if (step === 3) btn.disabled = !(hasServices && hasDate);
      if (step === 4) btn.disabled = !(hasServices && hasDate && hasTime);
    });
  }

  function goToStep(step, keepAlert = false) {
    if (!keepAlert) showAlert("");
    state.currentStep = step;

    document.querySelectorAll(".step-panel").forEach((panel) => {
      const panelStep = Number(panel.dataset.stepPanel);
      const active = panelStep === step;
      panel.hidden = !active;
      panel.classList.toggle("is-active", active);
    });

    syncStepperHeader();

    if (step === 2) loadMonthBlocks();

    if (step === 3) {
      loadDaySlots();
      startPolling();
    } else {
      stopPolling();
    }

    if (step === 4 && !state.confirmedBooking) {
      renderCheckoutSummary();
      const input = document.getElementById("coupon-code-input");
      if (input && input.value.trim() !== "" && !state.appliedCoupon) {
        applyCouponCode(input.value.trim(), true);
      }
    }
  }

  async function loadMonthBlocks() {
    const monthStr = `${state.calYear}-${String(state.calMonth + 1).padStart(2, "0")}`;
    try {
      const res = await fetch(`api/availability.php?month=${encodeURIComponent(monthStr)}`);
      if (res.ok) {
        const data = await res.json();
        state.blockedDates = data.blocked_dates || {};
      }
    } catch (_) {
      state.blockedDates = {};
    }
    renderCalendar();
  }

  function renderCalendar() {
    const label = document.getElementById("cal-month-label");
    const grid = document.getElementById("calendar-days");
    const toStep3 = document.getElementById("btn-to-step-3");
    if (!label || !grid) return;

    label.textContent = `${monthNames[state.calMonth]} ${state.calYear}`;

    const firstWeekday = new Date(state.calYear, state.calMonth, 1).getDay();
    const totalDays = new Date(state.calYear, state.calMonth + 1, 0).getDate();
    const todayIso = bootstrap.today;

    let html = "";
    for (let i = 0; i < firstWeekday; i++) {
      html += `<span class="cal-day-empty" aria-hidden="true"></span>`;
    }

    for (let day = 1; day <= totalDays; day++) {
      const iso = `${state.calYear}-${String(state.calMonth + 1).padStart(2, "0")}-${String(day).padStart(2, "0")}`;
      const weekday = new Date(state.calYear, state.calMonth, day).getDay();
      const isPast = iso < todayIso;
      const isSunday = weekday === 0;
      const blockReason = state.blockedDates[iso];
      const disabled = isPast || isSunday || Boolean(blockReason);
      const isSelected = state.selectedDate === iso && !disabled;
      const isToday = iso === todayIso;

      const title = blockReason
        ? blockReason
        : isSunday
        ? "Domingo — Estúdio fechado"
        : isPast
        ? "Data passada"
        : "Clique para ver horários";

      html += `
        <button
          type="button"
          class="cal-day ${isSelected ? "is-selected" : ""} ${isToday ? "is-today" : ""}"
          data-date="${iso}"
          title="${escapeHtml(title)}"
          ${disabled ? "disabled" : ""}
        >
          ${day}
        </button>
      `;
    }

    grid.innerHTML = html;

    if (state.selectedDate && state.blockedDates[state.selectedDate]) {
      state.selectedDate = null;
      state.selectedTime = null;
    }

    if (toStep3) toStep3.disabled = !state.selectedDate;

    grid.querySelectorAll(".cal-day:not(:disabled)").forEach((btn) => {
      btn.addEventListener("click", () => {
        state.selectedDate = btn.dataset.date;
        state.selectedTime = null;
        renderCalendar();
        syncStepperHeader();
        if (toStep3) toStep3.disabled = false;
        goToStep(3);
      });
    });
  }

  async function loadDaySlots(silent = false) {
    const container = document.getElementById("slots-container");
    const caption = document.getElementById("step3-date-caption");
    const toStep4 = document.getElementById("btn-to-step-4");
    const totals = getTotals();

    if (!state.selectedDate || !container) return;

    if (caption) {
      caption.textContent = `${formatLongDateBr(state.selectedDate)} • Duração estimada: ${formatDuration(totals.duration)}`;
    }

    if (!silent) {
      container.innerHTML = `<div class="slots-empty-box">Consultando horários em tempo real...</div>`;
    }

    try {
      const url = `api/availability.php?date=${encodeURIComponent(state.selectedDate)}&duration=${totals.duration}`;
      const res = await fetch(url, { cache: "no-store" });
      const data = await res.json();

      if (!res.ok) {
        container.innerHTML = `<div class="slots-empty-box">${escapeHtml(data.error || "Não foi possível carregar os horários.")}</div>`;
        return;
      }

      state.availability = data;
      renderSlotsGrid(data);
    } catch (_) {
      if (!silent) {
        container.innerHTML = `<div class="slots-empty-box">Erro de conexão ao consultar horários. Tente novamente.</div>`;
      }
    }

    if (toStep4) toStep4.disabled = !state.selectedTime;
  }

  function renderSlotsGrid(data) {
    const container = document.getElementById("slots-container");
    const toStep4 = document.getElementById("btn-to-step-4");
    if (!container) return;

    if (data.closed || !Array.isArray(data.slots) || data.slots.length === 0) {
      state.selectedTime = null;
      if (toStep4) toStep4.disabled = true;
      container.innerHTML = `
        <div class="slots-empty-box">
          <strong>Agenda indisponível para esta data</strong>
          <p>${escapeHtml(data.reason || "Não há horários disponíveis neste dia.")}</p>
        </div>
      `;
      return;
    }

    if (state.selectedTime) {
      const stillFree = data.slots.some((s) => s.time === state.selectedTime && s.selectable);
      if (!stillFree) {
        state.selectedTime = null;
        showAlert("O horário selecionado acabou de ser reservado. Por favor, escolha outro horário disponível.", "warning");
      }
    }

    const morning = data.slots.filter((s) => s.period === "morning");
    const afternoon = data.slots.filter((s) => s.period === "afternoon");

    const renderGroup = (title, items) => {
      if (!items.length) return "";
      const buttons = items
        .map((slot) => {
          const isSelected = state.selectedTime === slot.time && slot.selectable;
          let cls = "is-available";
          let badge = "Disponível";

          if (isSelected) {
            cls = "is-selected";
            badge = "Selecionado";
          } else if (slot.status === "reserved") {
            cls = "is-reserved";
            badge = "Reservado";
          } else if (!slot.selectable) {
            cls = "is-unavailable";
            badge = slot.label || "Indisponível";
          }

          return `
            <button
              type="button"
              class="slot-btn ${cls}"
              data-time="${slot.time}"
              title="${escapeHtml(slot.reason || badge)}"
              ${slot.selectable ? "" : "disabled"}
            >
              <strong>${slot.time}</strong>
              <span class="slot-status-badge">${escapeHtml(badge)}</span>
            </button>
          `;
        })
        .join("");

      return `
        <div class="slots-group">
          <h4 class="slots-group-title">${title}</h4>
          <div class="slots-grid">${buttons}</div>
        </div>
      `;
    };

    container.innerHTML = renderGroup("Manhã", morning) + renderGroup("Tarde", afternoon);

    container.querySelectorAll(".slot-btn.is-available, .slot-btn.is-selected").forEach((btn) => {
      btn.addEventListener("click", () => {
        state.selectedTime = btn.dataset.time;
        state.pendingIdempotencyKey = null;
        showAlert("");
        renderSlotsGrid(state.availability);
        syncStepperHeader();
        if (toStep4) toStep4.disabled = false;
      });
    });

    if (toStep4) toStep4.disabled = !state.selectedTime;
  }

  function startPolling() {
    stopPolling();
    state.pollTimer = window.setInterval(() => {
      if (state.currentStep === 3 && !document.hidden) {
        loadDaySlots(true);
      }
    }, 12000);
  }

  function stopPolling() {
    if (state.pollTimer) {
      clearInterval(state.pollTimer);
      state.pollTimer = null;
    }
  }

  // Cupom & Resumo Etapa 4
  async function applyCouponCode(rawCode, silent = false) {
    const code = rawCode.trim().toUpperCase();
    const feedback = document.getElementById("coupon-feedback");
    const rulesBox = document.getElementById("coupon-rules-box");
    const removeBtn = document.getElementById("btn-remove-coupon");

    if (!code) {
      if (!silent && feedback) {
        feedback.textContent = "Digite o código do cupom.";
        feedback.className = "coupon-feedback is-error";
      }
      return;
    }

    try {
      const res = await fetch("api/coupons/validate.php", {
        method: "POST",
        headers: { "Content-Type": "application/json" },
        body: JSON.stringify({
          code,
          service_ids: Array.from(state.selectedServiceIds),
        }),
      });
      const data = await res.json();

      if (!res.ok) {
        state.appliedCoupon = null;
        if (feedback) {
          feedback.textContent = data.error || "Cupom inválido.";
          feedback.className = "coupon-feedback is-error";
        }
        if (rulesBox) rulesBox.hidden = true;
        if (removeBtn) removeBtn.hidden = true;
        renderCheckoutSummary();
        return;
      }

      state.appliedCoupon = data.coupon;
      if (feedback) {
        feedback.textContent = `Cupom ${data.coupon.code} aplicado (${data.coupon.campaign_name})!`;
        feedback.className = "coupon-feedback is-ok";
      }
      if (rulesBox) {
        if (data.coupon.rules_text) {
          rulesBox.hidden = false;
          rulesBox.textContent = `Condições: ${data.coupon.rules_text}`;
        } else {
          rulesBox.hidden = true;
        }
      }
      if (removeBtn) removeBtn.hidden = false;
      renderCheckoutSummary();
    } catch (_) {
      if (feedback) {
        feedback.textContent = "Erro ao validar cupom. Tente novamente.";
        feedback.className = "coupon-feedback is-error";
      }
    }
  }

  function clearCoupon() {
    state.appliedCoupon = null;
    const input = document.getElementById("coupon-code-input");
    const feedback = document.getElementById("coupon-feedback");
    const rulesBox = document.getElementById("coupon-rules-box");
    const removeBtn = document.getElementById("btn-remove-coupon");
    if (input) input.value = "";
    if (feedback) {
      feedback.textContent = "";
      feedback.className = "coupon-feedback";
    }
    if (rulesBox) rulesBox.hidden = true;
    if (removeBtn) removeBtn.hidden = true;
    renderCheckoutSummary();
  }

  function renderCheckoutSummary() {
    const chosen = getSelectedServices();
    const totals = getTotals();

    const listEl = document.getElementById("checkout-services-list");
    const dateEl = document.getElementById("checkout-date");
    const timeEl = document.getElementById("checkout-time");
    const durEl = document.getElementById("checkout-duration");
    const subtotalEl = document.getElementById("checkout-subtotal");
    const discountRow = document.getElementById("checkout-discount-row");
    const couponLabelEl = document.getElementById("checkout-coupon-label");
    const discountEl = document.getElementById("checkout-discount");
    const priceEl = document.getElementById("checkout-price");
    const depositEl = document.getElementById("checkout-deposit");
    const remainingEl = document.getElementById("checkout-remaining");
    const formDepositHighlight = document.getElementById("form-deposit-highlight");
    const formRemainingHighlight = document.getElementById("form-remaining-highlight");

    if (listEl) {
      listEl.innerHTML = chosen
        .map(
          (s) => `
          <li>
            <span>${escapeHtml(s.name)} (${formatDuration(s.duration_minutes)})</span>
            <strong>${formatCurrency(s.price)}</strong>
          </li>`
        )
        .join("");
    }

    if (dateEl) dateEl.textContent = formatDateBr(state.selectedDate);
    if (timeEl && state.selectedTime) {
      const endTime = addMinutesToTime(state.selectedTime, totals.duration);
      timeEl.textContent = `${state.selectedTime} às ${endTime}`;
    }
    if (durEl) durEl.textContent = formatDuration(totals.duration);
    if (subtotalEl) subtotalEl.textContent = formatCurrency(totals.price);

    let effectiveTotal = totals.price;
    let depositAmount = null;
    let remainingAmount = null;

    if (state.appliedCoupon) {
      if (discountRow) discountRow.hidden = false;
      if (couponLabelEl) couponLabelEl.textContent = state.appliedCoupon.code;
      if (discountEl) discountEl.textContent = `- ${formatCurrency(state.appliedCoupon.discount_amount)}`;
      effectiveTotal = Number(state.appliedCoupon.total_price);
      depositAmount = state.appliedCoupon.deposit_amount !== undefined
        ? Number(state.appliedCoupon.deposit_amount)
        : null;
      remainingAmount = state.appliedCoupon.remaining_amount !== undefined
        ? Number(state.appliedCoupon.remaining_amount)
        : null;
    } else if (discountRow) {
      discountRow.hidden = true;
    }

    if (depositAmount === null || remainingAmount === null) {
      const calculatedBreakdown = calculateDepositBreakdown(effectiveTotal);
      depositAmount = calculatedBreakdown.depositAmount;
      remainingAmount = calculatedBreakdown.remainingAmount;
    }

    if (priceEl) priceEl.textContent = formatCurrency(effectiveTotal);
    if (depositEl) depositEl.textContent = formatCurrency(depositAmount);
    if (remainingEl) remainingEl.textContent = formatCurrency(remainingAmount);
    if (formDepositHighlight) formDepositHighlight.textContent = formatCurrency(depositAmount);
    if (formRemainingHighlight) formRemainingHighlight.textContent = formatCurrency(remainingAmount);
  }

  function stopPixTimers() {
    if (state.pixPollTimer) {
      clearInterval(state.pixPollTimer);
      state.pixPollTimer = null;
    }
    if (state.pixCountdownTimer) {
      clearInterval(state.pixCountdownTimer);
      state.pixCountdownTimer = null;
    }
  }

  function formatCountdownSeconds(totalSec) {
    const sec = Math.max(0, Math.floor(Number(totalSec || 0)));
    const mins = Math.floor(sec / 60);
    const rem = sec % 60;
    return `${String(mins).padStart(2, "0")}:${String(rem).padStart(2, "0")}`;
  }

  function setPixViewState(statusKey, messageText, remainingSeconds = 0, qrData = null) {
    const banner = document.getElementById("pix-status-banner");
    const activeWrap = document.getElementById("pix-active-qr-wrap");
    const expiredBox = document.getElementById("pix-expired-actions");
    const countdownEl = document.getElementById("pix-countdown");
    const qrImg = document.getElementById("pix-qrcode-img");
    const qrFallback = document.getElementById("pix-qrcode-fallback");
    const copyInput = document.getElementById("pix-copy-paste");

    if (banner) {
      banner.textContent = messageText;
      banner.className = `pix-status-banner ${
        statusKey === "paid"
          ? "is-paid"
          : statusKey === "expired" || statusKey === "cancelled"
          ? "is-expired"
          : "is-waiting"
      }`;
    }

    if (countdownEl) {
      countdownEl.textContent = statusKey === "pending"
        ? formatCountdownSeconds(remainingSeconds)
        : statusKey === "paid"
        ? "Confirmado"
        : "Expirado";
    }

    const showQr = statusKey === "pending" && remainingSeconds > 0 && qrData && qrData.qr_code_text;
    if (activeWrap) activeWrap.hidden = !showQr;
    if (expiredBox) expiredBox.hidden = !(statusKey === "expired" || statusKey === "cancelled");

    if (showQr) {
      if (copyInput) copyInput.value = qrData.qr_code_text || "";
      if (qrImg && qrFallback) {
        if (qrData.qr_code_image) {
          qrImg.src = qrData.qr_code_image;
          qrImg.hidden = false;
          qrFallback.hidden = true;
        } else {
          qrImg.removeAttribute("src");
          qrImg.hidden = true;
          qrFallback.hidden = false;
        }
      }
    } else if (copyInput) {
      copyInput.value = "";
    }
  }

  function enterOnlinePixScreen(booking) {
    stopPixTimers();

    const formView = document.getElementById("step4-form-view");
    const pixView = document.getElementById("step4-pix-view");
    const successView = document.getElementById("step4-success-view");
    const codeEl = document.getElementById("pix-booking-code");
    const amountEl = document.getElementById("pix-amount-value");
    const totalEl = document.getElementById("pix-total-value");
    const remainingEl = document.getElementById("pix-remaining-value");
    const copyFeedback = document.getElementById("pix-copy-feedback");

    if (formView) formView.hidden = true;
    if (successView) successView.hidden = true;
    if (pixView) pixView.hidden = false;
    if (copyFeedback) copyFeedback.textContent = "";

    const payment = booking.payment || {};
    const depositVal = Number(booking.deposit_amount ?? payment.amount ?? 0);
    const remainingVal = Number(booking.remaining_amount ?? Math.max(0, Number(booking.total_price || 0) - depositVal));
    state.activePixBooking = {
      booking,
      bookingCode: booking.booking_code,
      paymentToken: payment.payment_token || "",
      remainingSeconds: Number(payment.remaining_seconds || (bootstrap.pixExpirationMinutes || 15) * 60),
    };

    if (codeEl) codeEl.textContent = booking.booking_code;
    if (amountEl) amountEl.textContent = formatCurrency(depositVal);
    if (totalEl) totalEl.textContent = formatCurrency(booking.total_price);
    if (remainingEl) remainingEl.textContent = formatCurrency(remainingVal);

    setPixViewState(
      "pending",
      "Aguardando confirmação do pagamento do sinal...",
      state.activePixBooking.remainingSeconds,
      {
        qr_code_text: payment.qr_code_text,
        qr_code_image: payment.qr_code_image,
      }
    );

    syncStepperHeader();

    state.pixCountdownTimer = window.setInterval(() => {
      if (!state.activePixBooking) return;
      if (state.activePixBooking.remainingSeconds > 0) {
        state.activePixBooking.remainingSeconds -= 1;
        const countdownEl = document.getElementById("pix-countdown");
        if (countdownEl) {
          countdownEl.textContent = formatCountdownSeconds(state.activePixBooking.remainingSeconds);
        }
      } else {
        pollPixPaymentStatus();
      }
    }, 1000);

    state.pixPollTimer = window.setInterval(() => {
      if (!document.hidden && state.activePixBooking) {
        pollPixPaymentStatus();
      }
    }, 4000);
  }

  async function pollPixPaymentStatus() {
    if (!state.activePixBooking) return;
    const { bookingCode, paymentToken, booking } = state.activePixBooking;
    if (!bookingCode || !paymentToken) return;

    try {
      const url = `api/payments/status.php?booking_code=${encodeURIComponent(bookingCode)}`;
      const res = await fetch(url, {
        cache: "no-store",
        headers: { "X-Payment-Token": paymentToken },
      });
      if (!res.ok) return;

      const data = await res.json();
      state.activePixBooking.remainingSeconds = Number(data.remaining_seconds || 0);

      if ((data.deposit_status === "paid" || data.payment_status === "paid") && data.booking_status === "confirmed") {
        stopPixTimers();
        setPixViewState("paid", "Seu sinal foi recebido e seu agendamento está confirmado!", 0, null);

        booking.status = "confirmed";
        booking.status_label = data.booking_status_label || "Confirmado";
        booking.deposit_status = "paid";
        booking.balance_status = data.balance_status || "pending";
        booking.deposit_amount = data.deposit_amount ?? booking.deposit_amount;
        booking.remaining_amount = data.remaining_amount ?? booking.remaining_amount;
        state.confirmedBooking = booking;
        state.activePixBooking = null;

        renderConfirmationSuccess(booking, "Seu sinal foi recebido e seu agendamento está confirmado!");
        return;
      }

      if (data.payment_status === "expired" || data.payment_status === "cancelled" || data.booking_status === "cancelled") {
        stopPixTimers();
        const isAdminCancel = data.cancelled_reason === "admin";
        const msg = isAdminCancel
          ? "Este agendamento foi cancelado pela administração."
          : "O prazo de pagamento do sinal via Pix expirou e o horário foi liberado na agenda.";
        setPixViewState(data.payment_status, msg, 0, null);
        const retryBtn = document.getElementById("btn-retry-pix");
        if (retryBtn) retryBtn.hidden = !data.can_retry;
        return;
      }

      setPixViewState(
        "pending",
        "Aguardando confirmação do pagamento do sinal...",
        state.activePixBooking.remainingSeconds,
        {
          qr_code_text: data.qr_code_text,
          qr_code_image: data.qr_code_image,
        }
      );
    } catch (_) {
      // Mantém última visualização segura e tenta no próximo ciclo
    }
  }

  async function handleRetryPix() {
    if (!state.activePixBooking) return;
    const retryBtn = document.getElementById("btn-retry-pix");
    const { bookingCode, paymentToken, booking } = state.activePixBooking;
    if (!bookingCode || !paymentToken) return;

    if (retryBtn) {
      retryBtn.disabled = true;
      retryBtn.textContent = "Gerando novo Pix...";
    }
    showAlert("");

    try {
      const res = await fetch("api/payments/retry.php", {
        method: "POST",
        headers: {
          "Content-Type": "application/json",
          "X-Payment-Token": paymentToken,
        },
        body: JSON.stringify({ booking_code: bookingCode }),
      });
      const data = await res.json();

      if (res.status === 409) {
        stopPixTimers();
        state.activePixBooking = null;
        state.confirmedBooking = null;
        state.selectedTime = null;
        document.getElementById("step4-pix-view").hidden = true;
        document.getElementById("step4-form-view").hidden = false;
        goToStep(3, true);
        showAlert(data.error || "Este horário acabou de ser reservado por outra cliente. Escolha um novo horário.", "warning");
        await loadDaySlots();
        return;
      }

      if (!res.ok) {
        showAlert(data.error || "Não foi possível gerar novo código Pix.");
        return;
      }

      booking.payment = {
        ...(booking.payment || {}),
        ...(data.payment || {}),
        payment_token: paymentToken,
      };
      enterOnlinePixScreen(booking);
    } catch (_) {
      showAlert("Erro de conexão ao gerar novo código Pix. Tente novamente.");
    } finally {
      if (retryBtn) {
        retryBtn.disabled = false;
        retryBtn.textContent = "Gerar novo Pix para este horário";
      }
    }
  }

  function syncDepositConsentState() {
    const noRefundCheck = document.getElementById("deposit-no-refund-check");
    const submitBtn = document.getElementById("btn-submit-booking");
    if (submitBtn) {
      submitBtn.disabled = !Boolean(noRefundCheck?.checked);
    }
  }

  async function handleBookingSubmit(event) {
    event.preventDefault();
    showAlert("");

    const nameInput = document.getElementById("client-name");
    const phoneInput = document.getElementById("client-whatsapp");
    const notesInput = document.getElementById("client-notes");
    const noRefundCheck = document.getElementById("deposit-no-refund-check");
    const submitBtn = document.getElementById("btn-submit-booking");

    const clientName = (nameInput?.value || "").trim();
    const clientWhatsapp = (phoneInput?.value || "").trim();
    const notes = (notesInput?.value || "").trim();

    if (clientName.length < 3) {
      showAlert("Por favor, informe seu nome completo.");
      nameInput?.focus();
      return;
    }

    const digits = clientWhatsapp.replace(/\D/g, "");
    if (digits.length < 10) {
      showAlert("Por favor, informe um WhatsApp válido com DDD.");
      phoneInput?.focus();
      return;
    }

    if (!noRefundCheck?.checked) {
      showAlert("Confirme que está ciente do sinal obrigatório de 20% via Pix sem estorno em caso de cancelamento.");
      noRefundCheck?.focus();
      return;
    }

    if (!state.pendingIdempotencyKey) {
      state.pendingIdempotencyKey = `${Date.now()}-${Math.random().toString(36).slice(2, 8)}`;
    }

    submitBtn.disabled = true;
    submitBtn.textContent = "Reservando e gerando Pix do sinal...";

    try {
      const res = await fetch("api/bookings.php", {
        method: "POST",
        headers: { "Content-Type": "application/json" },
        body: JSON.stringify({
          service_ids: Array.from(state.selectedServiceIds),
          date: state.selectedDate,
          start_time: state.selectedTime,
          client_name: clientName,
          client_whatsapp: clientWhatsapp,
          notes,
          coupon_code: state.appliedCoupon ? state.appliedCoupon.code : "",
          no_refund_acknowledged: Boolean(noRefundCheck?.checked),
          idempotency_key: state.pendingIdempotencyKey,
        }),
      });

      const data = await res.json();

      if (res.status === 409) {
        state.selectedTime = null;
        state.pendingIdempotencyKey = null;
        goToStep(3, true);
        showAlert(
          data.error || "Este horário acabou de ser reservado por outra cliente. Atualizamos a grade para você escolher outro horário.",
          "warning"
        );
        await loadDaySlots();
        return;
      }

      if (!res.ok) {
        showAlert(data.error || "Não foi possível gerar o Pix do sinal.");
        return;
      }

      const booking = data.booking;
      state.confirmedBooking = booking;
      enterOnlinePixScreen(booking);
    } catch (_) {
      showAlert("Erro de conexão ao salvar seu agendamento. Tente novamente.");
    } finally {
      syncDepositConsentState();
      submitBtn.textContent = `Gerar Pix do Sinal (${Math.round(depositRate * 100)}%)`;
    }
  }

  function renderConfirmationSuccess(booking, customPaymentBanner = "") {
    stopPixTimers();

    const formView = document.getElementById("step4-form-view");
    const pixView = document.getElementById("step4-pix-view");
    const successView = document.getElementById("step4-success-view");
    const firstNameEl = document.getElementById("confirm-client-first");
    const codeEl = document.getElementById("confirm-code");
    const payMsgEl = document.getElementById("confirm-payment-message");
    const detailsBox = document.getElementById("confirm-details-box");
    const waBtn = document.getElementById("btn-whatsapp-confirm");
    const gcalBtn = document.getElementById("btn-google-calendar");

    if (formView) formView.hidden = true;
    if (pixView) pixView.hidden = true;
    if (successView) successView.hidden = false;

    const firstName = booking.client_name.split(" ")[0];
    if (firstNameEl) firstNameEl.textContent = firstName;
    if (codeEl) codeEl.textContent = booking.booking_code;

    if (payMsgEl) {
      payMsgEl.textContent = customPaymentBanner || "Seu sinal foi recebido e seu agendamento está confirmado!";
      payMsgEl.hidden = false;
    }

    const serviceNames = booking.services.map((s) => s.name).join(" + ");

    const discountLine = booking.coupon_code
      ? `<div><strong>Subtotal:</strong> ${formatCurrency(booking.subtotal_price)}</div>
         <div><strong>Desconto (${escapeHtml(booking.coupon_code)}):</strong> - ${formatCurrency(booking.discount_amount)}</div>`
      : "";

    const depositPaid = Number(booking.deposit_amount ?? 0);
    const remainingDue = Number(booking.remaining_amount ?? Math.max(0, Number(booking.total_price || 0) - depositPaid));

    if (detailsBox) {
      detailsBox.innerHTML = `
        <div><strong>Status do agendamento:</strong> Confirmado</div>
        <div><strong>Serviço(s):</strong> ${escapeHtml(serviceNames)}</div>
        <div><strong>Data:</strong> ${escapeHtml(formatLongDateBr(booking.date))}</div>
        <div><strong>Horário:</strong> ${escapeHtml(booking.start_time)} às ${escapeHtml(booking.end_time)} (${formatDuration(booking.total_duration_minutes)})</div>
        ${discountLine}
        <div><strong>Valor total:</strong> ${formatCurrency(booking.total_price)}</div>
        <div><strong>Sinal pago (20% Pix):</strong> ${formatCurrency(depositPaid)}</div>
        <div><strong>Saldo restante no atendimento (80%):</strong> ${formatCurrency(remainingDue)} (Pendente)</div>
        <div><strong>Endereço:</strong> ${escapeHtml(booking.studio_address)}</div>
      `;
    }

    const waMessage = [
      `Olá Helena! Acabei de realizar meu agendamento pelo site.`,
      ``,
      `*Código:* ${booking.booking_code}`,
      `*Cliente:* ${booking.client_name}`,
      `*Procedimento(s):* ${serviceNames}`,
      `*Data:* ${formatDateBr(booking.date)}`,
      `*Horário:* ${booking.start_time} às ${booking.end_time}`,
      booking.coupon_code ? `*Cupom:* ${booking.coupon_code} (-${formatCurrency(booking.discount_amount)})` : null,
      `*Valor total:* ${formatCurrency(booking.total_price)}`,
      `*Sinal pago (20% Pix):* ${formatCurrency(depositPaid)}`,
      `*Saldo restante (no atendimento):* ${formatCurrency(remainingDue)}`,
    ]
      .filter(Boolean)
      .join("\n");

    const targetWa = booking.helena_whatsapp || bootstrap.helenaWhatsapp;
    if (waBtn) waBtn.href = `https://wa.me/${targetWa}?text=${encodeURIComponent(waMessage)}`;
    if (gcalBtn) gcalBtn.href = buildGoogleCalendarUrl(booking, serviceNames);

    syncStepperHeader();
  }

  function toCalendarStamp(isoDate, hhmm) {
    const [y, m, d] = isoDate.split("-");
    const [hh, mm] = hhmm.split(":");
    return `${y}${m}${d}T${hh}${mm}00`;
  }

  function buildGoogleCalendarUrl(booking, serviceNames) {
    const start = toCalendarStamp(booking.date, booking.start_time);
    const end = toCalendarStamp(booking.date, booking.end_time);
    const params = new URLSearchParams({
      action: "TEMPLATE",
      text: `Helena Morelin — ${serviceNames}`,
      dates: `${start}/${end}`,
      ctz: "America/Sao_Paulo",
      location: booking.studio_address,
      details: `Código do agendamento: ${booking.booking_code}\nServiços: ${serviceNames}\nTolerância de atraso: até 15 minutos.`,
    });
    return `https://calendar.google.com/calendar/render?${params.toString()}`;
  }

  function downloadIcsFile(booking) {
    const serviceNames = booking.services.map((s) => s.name).join(" + ");
    const dtStart = toCalendarStamp(booking.date, booking.start_time);
    const dtEnd = toCalendarStamp(booking.date, booking.end_time);
    const nowStamp = new Date().toISOString().replace(/[-:]/g, "").slice(0, 15) + "Z";

    const ics = [
      "BEGIN:VCALENDAR",
      "VERSION:2.0",
      "PRODID:-//Helena Morelin//Agendamento//PT-BR",
      "BEGIN:VEVENT",
      `UID:${booking.booking_code}@helenamorelin`,
      `DTSTAMP:${nowStamp}`,
      `DTSTART;TZID=America/Sao_Paulo:${dtStart}`,
      `DTEND;TZID=America/Sao_Paulo:${dtEnd}`,
      `SUMMARY:Helena Morelin - ${serviceNames}`,
      `LOCATION:${booking.studio_address}`,
      `DESCRIPTION:Código ${booking.booking_code}. Tolerância de atraso de até 15 minutos.`,
      "END:VEVENT",
      "END:VCALENDAR",
    ].join("\r\n");

    const blob = new Blob([ics], { type: "text/calendar;charset=utf-8" });
    const url = URL.createObjectURL(blob);
    const a = document.createElement("a");
    a.href = url;
    a.download = `agendamento-${booking.booking_code}.ics`;
    document.body.appendChild(a);
    a.click();
    a.remove();
    URL.revokeObjectURL(url);
  }

  function applyPhoneMask(input) {
    if (!input) return;
    input.addEventListener("input", () => {
      const digits = input.value.replace(/\D/g, "").slice(0, 11);
      if (digits.length > 6) {
        input.value = `(${digits.slice(0, 2)}) ${digits.slice(2, 7)}-${digits.slice(7)}`;
      } else if (digits.length > 2) {
        input.value = `(${digits.slice(0, 2)}) ${digits.slice(2)}`;
      } else if (digits.length > 0) {
        input.value = `(${digits}`;
      }
    });
  }

  function bindStepperEvents() {
    document.querySelectorAll(".step-item").forEach((btn) => {
      btn.addEventListener("click", () => {
        if (btn.disabled || state.confirmedBooking) return;
        goToStep(Number(btn.dataset.step));
      });
    });

    document.getElementById("btn-to-step-2")?.addEventListener("click", () => goToStep(2));
    document.getElementById("btn-back-to-1")?.addEventListener("click", () => goToStep(1));
    document.getElementById("btn-to-step-3")?.addEventListener("click", () => goToStep(3));
    document.getElementById("btn-back-to-2")?.addEventListener("click", () => goToStep(2));
    document.getElementById("btn-to-step-4")?.addEventListener("click", () => goToStep(4));
    document.getElementById("btn-back-to-3")?.addEventListener("click", () => goToStep(3));

    document.getElementById("cal-prev-month")?.addEventListener("click", () => {
      const minYear = Number(bootstrap.today.slice(0, 4));
      const minMonth = Number(bootstrap.today.slice(5, 7)) - 1;
      if (state.calYear === minYear && state.calMonth <= minMonth) return;

      state.calMonth -= 1;
      if (state.calMonth < 0) {
        state.calMonth = 11;
        state.calYear -= 1;
      }
      loadMonthBlocks();
    });

    document.getElementById("cal-next-month")?.addEventListener("click", () => {
      state.calMonth += 1;
      if (state.calMonth > 11) {
        state.calMonth = 0;
        state.calYear += 1;
      }
      loadMonthBlocks();
    });

    document.getElementById("btn-apply-coupon")?.addEventListener("click", () => {
      const input = document.getElementById("coupon-code-input");
      applyCouponCode(input?.value || "");
    });

    document.getElementById("btn-remove-coupon")?.addEventListener("click", clearCoupon);

    document.getElementById("booking-confirm-form")?.addEventListener("submit", handleBookingSubmit);
    document.getElementById("deposit-no-refund-check")?.addEventListener("change", syncDepositConsentState);
    syncDepositConsentState();
    applyPhoneMask(document.getElementById("client-whatsapp"));

    document.getElementById("btn-copy-pix-code")?.addEventListener("click", async () => {
      const codeInput = document.getElementById("pix-copy-paste");
      const feedback = document.getElementById("pix-copy-feedback");
      const val = (codeInput?.value || "").trim();
      if (!val) return;
      try {
        if (navigator.clipboard && window.isSecureContext) {
          await navigator.clipboard.writeText(val);
        } else {
          codeInput.focus();
          codeInput.select();
          document.execCommand("copy");
        }
        if (feedback) feedback.textContent = "Código Pix copiado!";
      } catch (_) {
        if (feedback) feedback.textContent = "Selecione e copie o código acima manualmente.";
      }
    });

    document.getElementById("btn-retry-pix")?.addEventListener("click", handleRetryPix);

    document.getElementById("btn-pix-choose-another-time")?.addEventListener("click", () => {
      stopPixTimers();
      state.activePixBooking = null;
      state.confirmedBooking = null;
      state.selectedTime = null;
      state.pendingIdempotencyKey = null;
      document.getElementById("step4-pix-view").hidden = true;
      document.getElementById("step4-form-view").hidden = false;
      goToStep(3);
    });

    const resetBookingFlow = () => {
      stopPixTimers();
      state.activePixBooking = null;
      state.confirmedBooking = null;
      state.selectedServiceIds.clear();
      state.selectedDate = null;
      state.selectedTime = null;
      state.pendingIdempotencyKey = null;
      clearCoupon();
      document.getElementById("booking-confirm-form")?.reset();
      syncDepositConsentState();
      document.getElementById("step4-form-view").hidden = false;
      document.getElementById("step4-pix-view").hidden = true;
      document.getElementById("step4-success-view").hidden = true;
      renderServicePickers();
      updateSummaryUI();
      goToStep(1);
    };

    document.getElementById("btn-cancel-pix-view")?.addEventListener("click", resetBookingFlow);

    document.getElementById("btn-download-ics")?.addEventListener("click", () => {
      if (state.confirmedBooking) downloadIcsFile(state.confirmedBooking);
    });

    document.getElementById("btn-new-booking")?.addEventListener("click", resetBookingFlow);

    document.addEventListener("visibilitychange", () => {
      if (!document.hidden && state.activePixBooking) {
        pollPixPaymentStatus();
      }
    });

    window.addEventListener("focus", () => {
      if (state.currentStep === 3) loadDaySlots(true);
      if (state.activePixBooking) pollPixPaymentStatus();
    });
  }

  document.addEventListener("DOMContentLoaded", () => {
    initHeaderAndReveal();
    initCatalog();
    initGallery();
    renderServicePickers();
    updateSummaryUI();
    bindStepperEvents();
  });
})();
