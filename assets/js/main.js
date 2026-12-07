(() => {
  const bootstrap = window.__HELENA_BOOTSTRAP__ || {
    services: [],
    helenaWhatsapp: "5514999999999",
    studioAddress: "Rua Manoel Vieira Júnior, 922 - Jardim Europa, Ourinhos - SP",
    today: new Date().toISOString().slice(0, 10),
    dbReady: true,
  };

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

    if (state.appliedCoupon) {
      if (discountRow) discountRow.hidden = false;
      if (couponLabelEl) couponLabelEl.textContent = state.appliedCoupon.code;
      if (discountEl) discountEl.textContent = `- ${formatCurrency(state.appliedCoupon.discount_amount)}`;
      if (priceEl) priceEl.textContent = formatCurrency(state.appliedCoupon.total_price);
    } else {
      if (discountRow) discountRow.hidden = true;
      if (priceEl) priceEl.textContent = formatCurrency(totals.price);
    }
  }

  async function handleBookingSubmit(event) {
    event.preventDefault();
    showAlert("");

    const nameInput = document.getElementById("client-name");
    const phoneInput = document.getElementById("client-whatsapp");
    const notesInput = document.getElementById("client-notes");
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

    if (!state.pendingIdempotencyKey) {
      state.pendingIdempotencyKey = `${Date.now()}-${Math.random().toString(36).slice(2, 8)}`;
    }

    submitBtn.disabled = true;
    submitBtn.textContent = "Validando e reservando...";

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
          idempotency_key: state.pendingIdempotencyKey,
        }),
      });

      const data = await res.json();

      if (res.status === 409) {
        // Preserva nome, WhatsApp, observações e cupom já preenchidos e volta para escolher outro horário!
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
        showAlert(data.error || "Não foi possível confirmar o agendamento.");
        return;
      }

      state.confirmedBooking = data.booking;
      renderConfirmationSuccess(data.booking);
    } catch (_) {
      showAlert("Erro de conexão ao salvar seu agendamento. Tente novamente.");
    } finally {
      submitBtn.disabled = false;
      submitBtn.textContent = "Confirmar Agendamento";
    }
  }

  function renderConfirmationSuccess(booking) {
    const formView = document.getElementById("step4-form-view");
    const successView = document.getElementById("step4-success-view");
    const firstNameEl = document.getElementById("confirm-client-first");
    const codeEl = document.getElementById("confirm-code");
    const detailsBox = document.getElementById("confirm-details-box");
    const waBtn = document.getElementById("btn-whatsapp-confirm");
    const gcalBtn = document.getElementById("btn-google-calendar");

    if (formView) formView.hidden = true;
    if (successView) successView.hidden = false;

    const firstName = booking.client_name.split(" ")[0];
    if (firstNameEl) firstNameEl.textContent = firstName;
    if (codeEl) codeEl.textContent = booking.booking_code;

    const serviceNames = booking.services.map((s) => s.name).join(" + ");

    const discountLine = booking.coupon_code
      ? `<div><strong>Subtotal:</strong> ${formatCurrency(booking.subtotal_price)}</div>
         <div><strong>Desconto (${escapeHtml(booking.coupon_code)}):</strong> - ${formatCurrency(booking.discount_amount)}</div>`
      : "";

    if (detailsBox) {
      detailsBox.innerHTML = `
        <div><strong>Serviço(s):</strong> ${escapeHtml(serviceNames)}</div>
        <div><strong>Data:</strong> ${escapeHtml(formatLongDateBr(booking.date))}</div>
        <div><strong>Horário:</strong> ${escapeHtml(booking.start_time)} às ${escapeHtml(booking.end_time)} (${formatDuration(booking.total_duration_minutes)})</div>
        ${discountLine}
        <div><strong>Valor total:</strong> ${formatCurrency(booking.total_price)}</div>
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
      `*Valor:* ${formatCurrency(booking.total_price)}`,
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
    applyPhoneMask(document.getElementById("client-whatsapp"));

    document.getElementById("btn-download-ics")?.addEventListener("click", () => {
      if (state.confirmedBooking) downloadIcsFile(state.confirmedBooking);
    });

    document.getElementById("btn-new-booking")?.addEventListener("click", () => {
      state.confirmedBooking = null;
      state.selectedServiceIds.clear();
      state.selectedDate = null;
      state.selectedTime = null;
      state.pendingIdempotencyKey = null;
      clearCoupon();
      document.getElementById("booking-confirm-form")?.reset();
      document.getElementById("step4-form-view").hidden = false;
      document.getElementById("step4-success-view").hidden = true;
      renderServicePickers();
      updateSummaryUI();
      goToStep(1);
    });

    window.addEventListener("focus", () => {
      if (state.currentStep === 3) loadDaySlots(true);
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
