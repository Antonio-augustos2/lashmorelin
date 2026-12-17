(() => {
  const bootstrap = window.__ADMIN_BOOTSTRAP__;
  if (!bootstrap) return;

  const state = {
    view: "day",
    date: bootstrap.today,
    dashboardMonth: bootstrap.currentMonth,
    services: [],
    campaigns: [],
    testimonials: [],
  };

  function showToast(message, isError = false) {
    const toast = document.getElementById("admin-toast");
    if (!toast) return;
    toast.hidden = false;
    toast.textContent = message;
    toast.className = `admin-toast ${isError ? "is-error" : ""}`;
    window.clearTimeout(toast._timer);
    toast._timer = window.setTimeout(() => {
      toast.hidden = true;
    }, 5000);
  }

  function escapeHtml(str) {
    return String(str ?? "")
      .replace(/&/g, "&amp;")
      .replace(/</g, "&lt;")
      .replace(/>/g, "&gt;")
      .replace(/"/g, "&quot;")
      .replace(/'/g, "&#039;");
  }

  function formatCurrency(val) {
    return Number(val || 0).toLocaleString("pt-BR", {
      style: "currency",
      currency: "BRL",
    });
  }

  function formatDateLong(iso) {
    const [y, m, d] = iso.split("-").map(Number);
    return new Date(y, m - 1, d).toLocaleDateString("pt-BR", {
      weekday: "long",
      day: "2-digit",
      month: "long",
      year: "numeric",
    });
  }

  function formatDateBr(iso) {
    if (!iso) return "";
    const [y, m, d] = iso.split("-");
    return `${d}/${m}/${y}`;
  }

  function shiftDate(iso, days) {
    const [y, m, d] = iso.split("-").map(Number);
    const dt = new Date(y, m - 1, d + days);
    return `${dt.getFullYear()}-${String(dt.getMonth() + 1).padStart(2, "0")}-${String(dt.getDate()).padStart(2, "0")}`;
  }

  async function apiFetch(url, options = {}) {
    const headers = {
      "Content-Type": "application/json",
      "X-CSRF-Token": bootstrap.csrfToken,
      ...(options.headers || {}),
    };

    const res = await fetch(url, { ...options, headers });
    const data = await res.json();

    if (res.status === 401) {
      window.location.reload();
      throw new Error("Sessão expirada.");
    }

    if (!res.ok) {
      throw new Error(data.error || "Erro na requisição.");
    }

    return data;
  }

  function statusBadgeInfo(status) {
    if (status === "awaiting_payment") return { cls: "status-awaiting", label: "Aguardando Sinal" };
    if (status === "completed") return { cls: "status-completed", label: "Concluído" };
    if (status === "cancelled") return { cls: "status-cancelled", label: "Cancelado" };
    return { cls: "status-confirmed", label: "Confirmado" };
  }

  function depositBadgeInfo(status) {
    if (status === "paid") return { cls: "status-completed", label: "Sinal PAGO" };
    if (status === "expired") return { cls: "status-block", label: "Sinal EXPIRADO" };
    if (status === "cancelled") return { cls: "status-cancelled", label: "Sinal CANCELADO" };
    if (status === "refunded") return { cls: "status-refunded", label: "Sinal ESTORNADO" };
    return { cls: "status-awaiting", label: "Sinal PENDENTE" };
  }

  function balanceBadgeInfo(status) {
    if (status === "paid") return { cls: "status-completed", label: "Saldo PAGO" };
    if (status === "partial") return { cls: "status-partial", label: "Saldo PARCIAL" };
    if (status === "cancelled") return { cls: "status-cancelled", label: "Saldo CANCELADO" };
    return { cls: "status-awaiting", label: "Saldo PENDENTE" };
  }

  // Tabs
  function initTabs() {
    document.querySelectorAll(".admin-tab").forEach((btn) => {
      btn.addEventListener("click", () => {
        const target = btn.dataset.tab;
        document.querySelectorAll(".admin-tab").forEach((b) => b.classList.toggle("is-active", b === btn));
        document.querySelectorAll(".tab-panel").forEach((panel) => {
          const active = panel.id === `tab-${target}`;
          panel.hidden = !active;
          panel.classList.toggle("is-active", active);
        });

        if (target === "dashboard") loadDashboard();
        if (target === "agenda") loadAgenda();
        if (target === "finance") loadFinanceTab();
        if (target === "blocks") loadBlocks();
        if (target === "campaigns") loadCampaigns();
        if (target === "testimonials") loadTestimonials();
        if (target === "services") loadAdminServices();
        if (target === "gmail") loadGmailStatus();
      });
    });
  }

  // DASHBOARD MENSAL
  async function loadDashboard() {
    const listEl = document.getElementById("dashboard-bookings-list");
    if (!listEl) return;
    listEl.innerHTML = `<div class="empty-state">Carregando indicadores do mês...</div>`;

    try {
      const data = await apiFetch(`api/admin/dashboard.php?month=${encodeURIComponent(state.dashboardMonth)}`);
      const m = data.metrics;

      document.getElementById("dash-total").textContent = m.total_bookings;
      document.getElementById("dash-confirmed").textContent = m.confirmed_count;
      document.getElementById("dash-completed").textContent = m.completed_count;
      document.getElementById("dash-cancelled").textContent = m.cancelled_count;
      document.getElementById("dash-collected").textContent = formatCurrency(m.collected_revenue);
      document.getElementById("dash-projected").textContent = formatCurrency(m.projected_revenue);

      if (!data.bookings.length) {
        listEl.innerHTML = `<div class="empty-state">Nenhum agendamento registrado neste mês.</div>`;
        return;
      }

      listEl.innerHTML = data.bookings
        .map((b) => {
          const badge = statusBadgeInfo(b.status);
          const depBadge = depositBadgeInfo(b.deposit_status);
          const balBadge = balanceBadgeInfo(b.balance_status);
          return `
            <div class="item-card">
              <div style="flex:1;min-width:240px;">
                <strong>${formatDateBr(b.booking_date)} • ${b.start_time}–${b.end_time}</strong>
                <div class="booking-meta">
                  ${escapeHtml(b.client_name)} (${escapeHtml(b.booking_code)}) • Total: <strong>${formatCurrency(b.total_price)}</strong>
                  ${b.coupon_code ? ` • Cupom ${escapeHtml(b.coupon_code)}` : ""}
                </div>
                <div class="booking-meta">
                  Sinal (20% Pix): <strong>${formatCurrency(b.deposit_amount)}</strong> •
                  Saldo (80%): <strong>${formatCurrency(b.remaining_amount)}</strong> •
                  Recebido: <strong>${formatCurrency(b.total_received)}</strong> •
                  Devido: <strong>${formatCurrency(b.balance_due)}</strong>
                </div>
              </div>
              <div class="booking-actions">
                <span class="status-badge ${depBadge.cls}">${depBadge.label}</span>
                <span class="status-badge ${balBadge.cls}">${balBadge.label}</span>
                <span class="status-badge ${badge.cls}">${badge.label}</span>
              </div>
            </div>
          `;
        })
        .join("");
    } catch (err) {
      listEl.innerHTML = `<div class="empty-state">${escapeHtml(err.message)}</div>`;
    }
  }

  // AGENDA (DIA / SEMANA)
  async function loadAgenda() {
    const listEl = document.getElementById("agenda-list");
    const captionEl = document.getElementById("agenda-range-caption");
    if (!listEl) return;

    listEl.innerHTML = `<div class="empty-state">Carregando agenda...</div>`;

    try {
      const data = await apiFetch(
        `api/admin/bookings.php?view=${encodeURIComponent(state.view)}&date=${encodeURIComponent(state.date)}`
      );

      document.getElementById("metric-confirmed").textContent = data.summary.confirmed_count;
      document.getElementById("metric-completed").textContent = data.summary.completed_count;
      document.getElementById("metric-collected").textContent = formatCurrency(data.summary.collected_revenue);
      document.getElementById("metric-projected").textContent = `${formatCurrency(data.summary.projected_revenue)} / ${data.summary.cancelled_count} canc.`;

      if (captionEl) {
        captionEl.textContent =
          data.view === "week"
            ? `Semana de ${formatDateLong(data.range_start)} até ${formatDateLong(data.range_end)}`
            : `Exibindo agenda de ${formatDateLong(data.range_start)}`;
      }

      renderAgendaGroups(data.bookings, data.blocks);
    } catch (err) {
      listEl.innerHTML = `<div class="empty-state">${escapeHtml(err.message)}</div>`;
    }
  }

  function renderAgendaGroups(bookings, blocks) {
    const listEl = document.getElementById("agenda-list");
    if (!listEl) return;

    if (!bookings.length && !blocks.length) {
      listEl.innerHTML = `<div class="empty-state">Nenhum agendamento ou bloqueio encontrado neste período.</div>`;
      return;
    }

    const grouped = new Map();
    const ensureDay = (d) => {
      if (!grouped.has(d)) grouped.set(d, { bookings: [], blocks: [] });
      return grouped.get(d);
    };

    bookings.forEach((b) => ensureDay(b.booking_date).bookings.push(b));
    blocks.forEach((bl) => ensureDay(bl.block_date).blocks.push(bl));

    const sortedDates = Array.from(grouped.keys()).sort();

    listEl.innerHTML = sortedDates
      .map((isoDate) => {
        const group = grouped.get(isoDate);

        const blocksHtml = group.blocks
          .map(
            (bl) => `
            <div class="block-row">
              <div>
                <span class="status-badge status-block">
                  ${bl.is_full_day ? "Dia bloqueado" : `Bloqueio ${bl.start_time} – ${bl.end_time}`}
                </span>
                <div class="booking-meta">${escapeHtml(bl.reason)}</div>
              </div>
              <button type="button" class="btn btn-ghost btn-sm js-remove-block" data-block-id="${bl.id}">
                Liberar bloqueio
              </button>
            </div>`
          )
          .join("");

        const bookingsHtml = group.bookings
          .map((b) => {
            const servicesTxt = b.services.map((s) => s.name).join(" + ");
            const badge = statusBadgeInfo(b.status);
            const waDigits =
              b.client_whatsapp_digits.startsWith("55") && b.client_whatsapp_digits.length >= 12
                ? b.client_whatsapp_digits
                : `55${b.client_whatsapp_digits}`;

            const couponInfo = b.coupon_code
              ? ` • Cupom ${escapeHtml(b.coupon_code)} (-${formatCurrency(b.discount_amount)})`
              : "";
            const depBadge = depositBadgeInfo(b.deposit_status);
            const balBadge = balanceBadgeInfo(b.balance_status);
            const depPaid = b.deposit_status === "paid";

            const txChips = [
              b.deposit_txid ? `<span class="code-chip">txid: ${escapeHtml(b.deposit_txid)}</span>` : "",
              b.deposit_end_to_end_id ? `<span class="code-chip">e2e: ${escapeHtml(b.deposit_end_to_end_id)}</span>` : "",
            ]
              .filter(Boolean)
              .join(" ");

            const balanceEntriesHtml =
              Array.isArray(b.balance_payments) && b.balance_payments.length
                ? `<div class="booking-meta" style="margin-top:0.35rem;">
                    Recebimentos do saldo: ${b.balance_payments
                      .map(
                        (bp) =>
                          `${formatCurrency(bp.amount)} (${escapeHtml(bp.payment_method_label)}${
                            bp.transaction_ref ? ` • ref ${escapeHtml(bp.transaction_ref)}` : ""
                          }${bp.confirmed_by_username ? ` • ${escapeHtml(bp.confirmed_by_username)}` : ""})`
                      )
                      .join(" | ")}
                  </div>`
                : "";

            let actionBtns = "";
            if (b.status === "awaiting_payment") {
              actionBtns = `
                <button type="button" class="btn btn-outline btn-sm js-reconcile-efi" data-id="${b.id}">
                  Consultar na Efí
                </button>
                <button type="button" class="btn btn-danger-outline btn-sm js-cancel-booking"
                  data-booking-id="${b.id}" data-client="${escapeHtml(b.client_name)}" data-deposit-paid="0">
                  Cancelar
                </button>`;
            } else if (b.status === "confirmed") {
              if (depPaid && b.balance_due > 0) {
                actionBtns += `
                  <button type="button" class="btn btn-primary btn-sm js-open-balance"
                    data-id="${b.id}"
                    data-client="${escapeHtml(b.client_name)}"
                    data-total="${b.total_price}"
                    data-deposit="${b.deposit_amount}"
                    data-remaining="${b.remaining_amount}"
                    data-balance-paid="${b.balance_paid_amount}"
                    data-balance-due="${b.balance_due}">
                    Registrar pagamento do saldo
                  </button>`;
              }
              if (depPaid) {
                actionBtns += `
                  <button type="button" class="btn btn-outline btn-sm js-complete-booking" data-id="${b.id}">
                    Concluir Atendimento
                  </button>`;
              }
              actionBtns += `
                <button type="button" class="btn btn-danger-outline btn-sm js-cancel-booking"
                  data-booking-id="${b.id}" data-client="${escapeHtml(b.client_name)}" data-deposit-paid="${depPaid ? "1" : "0"}">
                  Cancelar
                </button>`;
            } else if (b.status === "completed") {
              if (depPaid && b.balance_due > 0) {
                actionBtns = `
                  <button type="button" class="btn btn-primary btn-sm js-open-balance"
                    data-id="${b.id}"
                    data-client="${escapeHtml(b.client_name)}"
                    data-total="${b.total_price}"
                    data-deposit="${b.deposit_amount}"
                    data-remaining="${b.remaining_amount}"
                    data-balance-paid="${b.balance_paid_amount}"
                    data-balance-due="${b.balance_due}">
                    Registrar pagamento do saldo
                  </button>`;
              }
            } else if (b.status === "cancelled" && depPaid) {
              actionBtns = `
                <button type="button" class="btn btn-outline btn-sm js-reactivate-booking"
                  data-booking-id="${b.id}" data-client="${escapeHtml(b.client_name)}">
                  Reativar horário
                </button>`;
            }

            return `
            <div class="booking-row ${b.status === "cancelled" ? "is-cancelled" : ""}">
              <div style="flex:1;min-width:280px;">
                <span class="booking-time-pill">${b.start_time} – ${b.end_time} (${b.total_duration_minutes} min)</span>
                <div class="booking-client">${escapeHtml(b.client_name)} • ${escapeHtml(b.booking_code)}</div>
                <div class="booking-meta">
                  ${escapeHtml(servicesTxt)} • Valor total: <strong>${formatCurrency(b.total_price)}</strong>${couponInfo}
                </div>
                <div class="finance-breakdown-grid">
                  <div>Sinal (20% Pix): <strong>${formatCurrency(b.deposit_amount)}</strong> (${escapeHtml(b.deposit_status_label)})</div>
                  <div>Saldo restante (80%): <strong>${formatCurrency(b.remaining_amount)}</strong> (${escapeHtml(b.balance_status_label)})</div>
                  <div>Total recebido: <strong>${formatCurrency(b.total_received)}</strong></div>
                  <div>Total devido: <strong>${formatCurrency(b.balance_due)}</strong></div>
                </div>
                ${txChips ? `<div class="booking-meta" style="margin-top:0.35rem;">${txChips}</div>` : ""}
                ${balanceEntriesHtml}
                <div class="booking-meta" style="margin-top:0.3rem;">
                  WhatsApp:
                  <a href="https://wa.me/${waDigits}" target="_blank" rel="noopener noreferrer" style="text-decoration:underline;">
                    ${escapeHtml(b.client_whatsapp)}
                  </a>
                  ${b.notes ? ` • Obs.: ${escapeHtml(b.notes)}` : ""}
                </div>
              </div>

              <div class="booking-actions">
                <span class="status-badge ${depBadge.cls}">${depBadge.label}</span>
                <span class="status-badge ${balBadge.cls}">${balBadge.label}</span>
                <span class="status-badge ${badge.cls}">${badge.label}</span>
                ${actionBtns}
              </div>
            </div>`;
          })
          .join("");

        return `
          <div class="day-group">
            <div class="day-group-header">${escapeHtml(formatDateLong(isoDate))}</div>
            ${blocksHtml}
            ${bookingsHtml}
          </div>
        `;
      })
      .join("");

    listEl.querySelectorAll(".js-cancel-booking").forEach((btn) => {
      btn.addEventListener("click", async () => {
        const id = Number(btn.dataset.bookingId);
        const client = btn.dataset.client;
        const depositPaid = btn.dataset.depositPaid === "1";
        const confirmMsg = depositPaid
          ? `Cancelar o agendamento de ${client}? Os horários serão liberados e o sinal de 20% NÃO será devolvido/estornado conforme política de agendamento.`
          : `Cancelar o agendamento de ${client}? Os horários serão liberados no site.`;
        if (!window.confirm(confirmMsg)) return;
        try {
          const res = await apiFetch("api/admin/bookings.php", {
            method: "POST",
            body: JSON.stringify({ action: "cancel", booking_id: id }),
          });
          showToast(res.message);
          loadAgenda();
          loadDashboard();
        } catch (err) {
          showToast(err.message, true);
        }
      });
    });

    listEl.querySelectorAll(".js-reactivate-booking").forEach((btn) => {
      btn.addEventListener("click", async () => {
        const id = Number(btn.dataset.bookingId);
        const client = btn.dataset.client;
        if (!window.confirm(`Reativar o agendamento de ${client}? O sistema verificará se os horários seguem livres.`)) return;
        try {
          const res = await apiFetch("api/admin/bookings.php", {
            method: "POST",
            body: JSON.stringify({ action: "reactivate", booking_id: id }),
          });
          showToast(res.message);
          loadAgenda();
          loadDashboard();
        } catch (err) {
          showToast(err.message, true);
        }
      });
    });

    listEl.querySelectorAll(".js-open-balance").forEach((btn) => {
      btn.addEventListener("click", () => openBalanceModal(btn.dataset));
    });

    listEl.querySelectorAll(".js-reconcile-efi").forEach((btn) => {
      btn.addEventListener("click", () => handleReconcileEfi(Number(btn.dataset.id)));
    });

    listEl.querySelectorAll(".js-complete-booking").forEach((btn) => {
      btn.addEventListener("click", async () => {
        try {
          const res = await apiFetch("api/admin/bookings.php", {
            method: "POST",
            body: JSON.stringify({ action: "complete", booking_id: Number(btn.dataset.id) }),
          });
          showToast(res.message);
          loadAgenda();
          loadDashboard();
        } catch (err) {
          showToast(err.message, true);
        }
      });
    });

    listEl.querySelectorAll(".js-remove-block").forEach((btn) => {
      btn.addEventListener("click", async () => {
        try {
          const res = await apiFetch("api/admin/blocks.php", {
            method: "DELETE",
            body: JSON.stringify({ id: Number(btn.dataset.blockId) }),
          });
          showToast(res.message);
          loadAgenda();
        } catch (err) {
          showToast(err.message, true);
        }
      });
    });
  }

  // Modal de Pagamento do Saldo Restante (80%)
  function openBalanceModal(dataset) {
    const modal = document.getElementById("payment-modal");
    if (!modal) return;
    const due = Number(dataset.balanceDue || 0);
    document.getElementById("pay-booking-id").value = dataset.id;
    document.getElementById("payment-modal-subtitle").textContent = `Cliente: ${dataset.client}`;
    const summaryBox = document.getElementById("pay-balance-summary");
    if (summaryBox) {
      summaryBox.innerHTML = `
        <div>Valor total do serviço: <strong>${formatCurrency(dataset.total || 0)}</strong></div>
        <div>Sinal pago (20% Pix): <strong>${formatCurrency(dataset.deposit || 0)}</strong></div>
        <div>Saldo restante total (80%): <strong>${formatCurrency(dataset.remaining || 0)}</strong> (Já pago: ${formatCurrency(dataset.balancePaid || 0)})</div>
        <div>Saldo devido restante: <strong>${formatCurrency(due)}</strong></div>
      `;
    }
    const amtInput = document.getElementById("pay-amount");
    if (amtInput) {
      amtInput.value = due.toFixed(2);
      amtInput.max = due.toFixed(2);
    }
    document.getElementById("pay-method").value = "pix";
    document.getElementById("pay-tx-ref").value = "";
    document.getElementById("pay-notes").value = "";
    document.getElementById("pay-mark-completed").checked = true;
    modal.hidden = false;
  }

  async function handleReconcileEfi(bookingId) {
    if (!bookingId) return;
    try {
      const res = await apiFetch("api/admin/payments.php", {
        method: "POST",
        body: JSON.stringify({ action: "reconcile_efi", booking_id: bookingId }),
      });
      showToast(res.message);
      loadAgenda();
      loadDashboard();
      if (!document.getElementById("tab-finance")?.hidden) {
        loadFinanceTab();
      }
    } catch (err) {
      showToast(err.message, true);
    }
  }

  function initPaymentModal() {
    const modal = document.getElementById("payment-modal");
    const form = document.getElementById("payment-modal-form");

    document.querySelectorAll("[data-close-payment-modal]").forEach((el) => {
      el.addEventListener("click", () => {
        if (modal) modal.hidden = true;
      });
    });

    form?.addEventListener("submit", async (e) => {
      e.preventDefault();
      try {
        const res = await apiFetch("api/admin/bookings.php", {
          method: "POST",
          body: JSON.stringify({
            action: "register_balance_payment",
            booking_id: Number(document.getElementById("pay-booking-id").value),
            amount: document.getElementById("pay-amount").value,
            payment_method: document.getElementById("pay-method").value,
            transaction_ref: document.getElementById("pay-tx-ref").value,
            notes: document.getElementById("pay-notes").value,
            mark_completed: document.getElementById("pay-mark-completed").checked,
          }),
        });
        if (modal) modal.hidden = true;
        showToast(res.message);
        loadAgenda();
        loadDashboard();
        if (!document.getElementById("tab-finance")?.hidden) {
          loadFinanceTab();
        }
      } catch (err) {
        showToast(err.message, true);
      }
    });
  }

  // BLOQUEIOS MANUAIS
  async function loadBlocks() {
    const container = document.getElementById("blocks-list");
    if (!container) return;
    container.innerHTML = `<div class="empty-state">Carregando bloqueios...</div>`;

    try {
      const data = await apiFetch(`api/admin/blocks.php?from=${encodeURIComponent(bootstrap.today)}`);
      if (!data.blocks.length) {
        container.innerHTML = `<div class="empty-state">Nenhum bloqueio futuro cadastrado.</div>`;
        return;
      }

      container.innerHTML = data.blocks
        .map(
          (bl) => `
          <div class="item-card">
            <div>
              <strong>${escapeHtml(formatDateLong(bl.block_date))}</strong>
              <div class="booking-meta">
                ${bl.is_full_day ? "Dia inteiro" : `${bl.start_time} às ${bl.end_time}`} • ${escapeHtml(bl.reason)}
              </div>
            </div>
            <button type="button" class="btn btn-danger-outline btn-sm js-delete-block" data-id="${bl.id}">Remover</button>
          </div>`
        )
        .join("");

      container.querySelectorAll(".js-delete-block").forEach((btn) => {
        btn.addEventListener("click", async () => {
          try {
            const res = await apiFetch("api/admin/blocks.php", {
              method: "DELETE",
              body: JSON.stringify({ id: Number(btn.dataset.id) }),
            });
            showToast(res.message);
            loadBlocks();
          } catch (err) {
            showToast(err.message, true);
          }
        });
      });
    } catch (err) {
      container.innerHTML = `<div class="empty-state">${escapeHtml(err.message)}</div>`;
    }
  }

  function initBlocksForm() {
    const fullDayCheck = document.getElementById("block-full-day");
    const timePair = document.getElementById("block-time-pair");
    const form = document.getElementById("block-form");

    fullDayCheck?.addEventListener("change", () => {
      if (timePair) timePair.style.display = fullDayCheck.checked ? "none" : "grid";
    });

    form?.addEventListener("submit", async (e) => {
      e.preventDefault();
      try {
        const res = await apiFetch("api/admin/blocks.php", {
          method: "POST",
          body: JSON.stringify({
            block_date: document.getElementById("block-date").value,
            is_full_day: fullDayCheck.checked,
            start_time: document.getElementById("block-start-time").value,
            end_time: document.getElementById("block-end-time").value,
            reason: document.getElementById("block-reason").value,
          }),
        });
        showToast(res.message);
        loadBlocks();
      } catch (err) {
        showToast(err.message, true);
      }
    });
  }

  function formatDateTimeBr(isoStr) {
    if (!isoStr) return "";
    const normalized = String(isoStr).replace("T", " ");
    const [datePart, timePart] = normalized.split(" ");
    const [y, m, d] = (datePart || "").split("-");
    const hhmm = (timePart || "00:00").slice(0, 5);
    return `${d}/${m}/${y} ${hhmm}`;
  }

  function lifecycleBadge(stateKey) {
    switch (stateKey) {
      case "active_now":
        return { cls: "status-completed", label: "Ativa agora" };
      case "scheduled_future":
        return { cls: "status-confirmed", label: "Agendada (futura)" };
      case "expired":
        return { cls: "status-block", label: "Encerrada" };
      default:
        return { cls: "status-cancelled", label: "Desativada" };
    }
  }

  // CUPONS & CAMPANHAS SAZONAIS
  async function loadCampaigns() {
    const container = document.getElementById("campaigns-list");
    const summaryBox = document.getElementById("campaigns-status-summary");
    if (!container) return;
    container.innerHTML = `<div class="empty-state">Carregando campanhas...</div>`;

    try {
      const data = await apiFetch("api/admin/campaigns.php");
      state.campaigns = data.campaigns || [];

      if (summaryBox) {
        const activeTheme = data.active_theme;
        const futureCount = state.campaigns.filter((c) => c.lifecycle_state === "scheduled_future").length;
        const expiredCount = state.campaigns.filter((c) => c.lifecycle_state === "expired").length;
        const activeTxt = activeTheme
          ? `Tema ativo no site agora: <strong>${escapeHtml(activeTheme.name)}</strong> (${escapeHtml(activeTheme.badge)}) • Cards: ${escapeHtml(activeTheme.decoration_density)} • Animações: ${escapeHtml(activeTheme.animation_intensity)}`
          : `Tema ativo no site agora: <strong>Padrão (Lilás, Rosa &amp; Roxo)</strong>`;

        summaryBox.innerHTML = `
          <strong>Status do Tema Sazonal (${escapeHtml(data.timezone || "America/Sao_Paulo")})</strong>
          <p class="panel-desc" style="margin:0.35rem 0 0;">
            ${activeTxt} • Campanhas futuras: <strong>${futureCount}</strong> • Encerradas: <strong>${expiredCount}</strong>
          </p>
        `;
      }

      if (!state.campaigns.length) {
        container.innerHTML = `<div class="empty-state">Nenhuma campanha cadastrada ainda.</div>`;
        return;
      }

      container.innerHTML = state.campaigns
        .map((c) => {
          const discLabel = c.coupon_code
            ? `Cupom <strong>${escapeHtml(c.coupon_code)}</strong>: ${
                c.discount_type === "percent" ? `${c.discount_value}%` : formatCurrency(c.discount_value)
              }`
            : "Sem cupom (tema sazonal)";
          const themeLabel = c.seasonal_theme !== "default" ? ` • Tema: ${escapeHtml(c.seasonal_theme)}` : "";
          const modeLabel = c.activation_mode === "manual" ? "Ativação manual" : `Período: ${formatDateTimeBr(c.starts_at)} a ${formatDateTimeBr(c.ends_at)}`;
          const badge = lifecycleBadge(c.lifecycle_state);
          const previewBtn = c.seasonal_theme !== "default"
            ? `<a href="./?preview_campaign=${c.id}" target="_blank" rel="noopener noreferrer" class="btn btn-ghost btn-sm">Prévia</a>`
            : "";

          return `
            <div class="item-card">
              <div>
                <strong>${escapeHtml(c.name)}</strong>
                <div class="booking-meta">${discLabel}${themeLabel}</div>
                <div class="booking-meta">${escapeHtml(modeLabel)}</div>
                <div class="booking-meta">Cards: ${escapeHtml(c.decoration_density)} • Animações: ${escapeHtml(c.animation_intensity)}</div>
              </div>
              <div class="booking-actions">
                <span class="status-badge ${badge.cls}">${badge.label}</span>
                ${previewBtn}
                <button type="button" class="btn btn-ghost btn-sm js-edit-camp" data-id="${c.id}">Editar</button>
                <button type="button" class="btn btn-outline btn-sm js-toggle-camp" data-id="${c.id}" data-active="${c.is_active ? 1 : 0}">
                  ${c.is_active ? "Desativar" : "Ativar"}
                </button>
                <button type="button" class="btn btn-danger-outline btn-sm js-del-camp" data-id="${c.id}">Excluir</button>
              </div>
            </div>`;
        })
        .join("");

      container.querySelectorAll(".js-edit-camp").forEach((btn) => {
        btn.addEventListener("click", () => {
          const c = state.campaigns.find((item) => item.id === Number(btn.dataset.id));
          if (!c) return;
          document.getElementById("campaign-form-title").textContent = `Editando: ${c.name}`;
          document.getElementById("camp-id").value = c.id;
          document.getElementById("camp-name").value = c.name;
          document.getElementById("camp-code").value = c.coupon_code || "";
          document.getElementById("camp-min-order").value = c.min_order_value;
          document.getElementById("camp-discount-type").value = c.discount_type;
          document.getElementById("camp-discount-value").value = c.discount_value;
          document.getElementById("camp-starts-at").value = c.starts_at;
          document.getElementById("camp-ends-at").value = c.ends_at;
          document.getElementById("camp-rules").value = c.rules_text || "";
          document.getElementById("camp-theme").value = c.seasonal_theme;
          document.getElementById("camp-activation-mode").value = c.activation_mode || "scheduled";
          document.getElementById("camp-banner-text").value = c.banner_text || "";
          document.getElementById("camp-theme-start").value = c.theme_starts_at || "";
          document.getElementById("camp-theme-end").value = c.theme_ends_at || "";
          document.getElementById("camp-decor-density").value = c.card_decorations_enabled ? (c.decoration_density || "standard") : "off";
          document.getElementById("camp-anim-intensity").value = c.animations_enabled ? (c.animation_intensity || "standard") : "off";
          document.getElementById("camp-accent").value = c.theme_accent_color || "";
          document.getElementById("camp-banner-bg").value = c.theme_banner_bg || "";
          document.getElementById("camp-active").checked = c.is_active;

          const previewFormBtn = document.getElementById("btn-preview-campaign-form");
          if (previewFormBtn) {
            if (c.seasonal_theme !== "default") {
              previewFormBtn.href = `./?preview_campaign=${c.id}`;
              previewFormBtn.hidden = false;
            } else {
              previewFormBtn.hidden = true;
            }
          }

          document.querySelectorAll(".js-camp-service").forEach((chk) => {
            chk.checked = c.eligible_service_ids.includes(Number(chk.value));
          });
        });
      });

      container.querySelectorAll(".js-toggle-camp").forEach((btn) => {
        btn.addEventListener("click", async () => {
          try {
            const res = await apiFetch("api/admin/campaigns.php", {
              method: "PATCH",
              body: JSON.stringify({ id: Number(btn.dataset.id), is_active: btn.dataset.active !== "1" }),
            });
            showToast(res.message);
            loadCampaigns();
          } catch (err) {
            showToast(err.message, true);
          }
        });
      });

      container.querySelectorAll(".js-del-camp").forEach((btn) => {
        btn.addEventListener("click", async () => {
          if (!window.confirm("Excluir esta campanha? Os agendamentos anteriores preservam o histórico financeiro.")) return;
          try {
            const res = await apiFetch("api/admin/campaigns.php", {
              method: "DELETE",
              body: JSON.stringify({ id: Number(btn.dataset.id) }),
            });
            showToast(res.message);
            loadCampaigns();
          } catch (err) {
            showToast(err.message, true);
          }
        });
      });
    } catch (err) {
      container.innerHTML = `<div class="empty-state">${escapeHtml(err.message)}</div>`;
    }
  }

  function initCampaignForm() {
    const form = document.getElementById("campaign-form");
    const resetBtn = document.getElementById("btn-reset-campaign-form");
    const previewFormBtn = document.getElementById("btn-preview-campaign-form");

    const reset = () => {
      form?.reset();
      document.getElementById("camp-id").value = "";
      document.getElementById("campaign-form-title").textContent = "Nova Campanha / Cupom";
      document.querySelectorAll(".js-camp-service").forEach((chk) => (chk.checked = false));
      if (previewFormBtn) previewFormBtn.hidden = true;
    };

    resetBtn?.addEventListener("click", reset);

    form?.addEventListener("submit", async (e) => {
      e.preventDefault();
      const idVal = document.getElementById("camp-id").value;
      const eligibleIds = Array.from(document.querySelectorAll(".js-camp-service:checked")).map((c) => Number(c.value));
      const decorDensity = document.getElementById("camp-decor-density").value;
      const animIntensity = document.getElementById("camp-anim-intensity").value;

      try {
        const res = await apiFetch("api/admin/campaigns.php", {
          method: "POST",
          body: JSON.stringify({
            id: idVal ? Number(idVal) : undefined,
            name: document.getElementById("camp-name").value,
            coupon_code: document.getElementById("camp-code").value,
            min_order_value: Number(document.getElementById("camp-min-order").value || 0),
            discount_type: document.getElementById("camp-discount-type").value,
            discount_value: Number(document.getElementById("camp-discount-value").value || 0),
            starts_at: document.getElementById("camp-starts-at").value,
            ends_at: document.getElementById("camp-ends-at").value,
            eligible_service_ids: eligibleIds,
            rules_text: document.getElementById("camp-rules").value,
            seasonal_theme: document.getElementById("camp-theme").value,
            activation_mode: document.getElementById("camp-activation-mode").value,
            banner_text: document.getElementById("camp-banner-text").value,
            theme_starts_at: document.getElementById("camp-theme-start").value,
            theme_ends_at: document.getElementById("camp-theme-end").value,
            card_decorations_enabled: decorDensity !== "off",
            decoration_density: decorDensity,
            animations_enabled: animIntensity !== "off",
            animation_intensity: animIntensity,
            theme_accent_color: document.getElementById("camp-accent").value,
            theme_banner_bg: document.getElementById("camp-banner-bg").value,
            is_active: document.getElementById("camp-active").checked,
          }),
        });
        showToast(res.message);
        reset();
        loadCampaigns();
      } catch (err) {
        showToast(err.message, true);
      }
    });
  }

  // DEPOIMENTOS DO PORTFÓLIO
  async function loadTestimonials() {
    const container = document.getElementById("testimonials-list");
    if (!container) return;
    container.innerHTML = `<div class="empty-state">Carregando depoimentos...</div>`;

    try {
      const data = await apiFetch("api/admin/testimonials.php");
      state.testimonials = data.testimonials || [];
      if (!state.testimonials.length) {
        container.innerHTML = `<div class="empty-state">Nenhum depoimento cadastrado. Adicione relatos autorizados pelas clientes.</div>`;
        return;
      }

      container.innerHTML = state.testimonials
        .map(
          (t) => `
          <div class="item-card">
            <div style="flex:1;min-width:220px;">
              <strong>${escapeHtml(t.portfolio_title)}</strong>
              <div class="booking-meta">“${escapeHtml(t.quote_text)}”</div>
              <div class="booking-meta">
                ${t.client_display_name ? `Cliente: ${escapeHtml(t.client_display_name)} • ` : ""}
                ${t.service_name ? `Serviço: ${escapeHtml(t.service_name)} • ` : ""}
                ${t.consent_confirmed ? "Autorização confirmada" : "Sem autorização confirmada"}
              </div>
            </div>
            <div class="booking-actions">
              <span class="status-badge ${t.is_published ? "status-completed" : "status-cancelled"}">
                ${t.is_published ? "Publicado" : "Rascunho"}
              </span>
              <button type="button" class="btn btn-ghost btn-sm js-edit-test" data-id="${t.id}">Editar</button>
              <button type="button" class="btn btn-outline btn-sm js-toggle-test" data-id="${t.id}" data-pub="${t.is_published ? 1 : 0}">
                ${t.is_published ? "Ocultar" : "Publicar"}
              </button>
              <button type="button" class="btn btn-danger-outline btn-sm js-del-test" data-id="${t.id}">Excluir</button>
            </div>
          </div>`
        )
        .join("");

      container.querySelectorAll(".js-edit-test").forEach((btn) => {
        btn.addEventListener("click", () => {
          const t = state.testimonials.find((item) => item.id === Number(btn.dataset.id));
          if (!t) return;
          document.getElementById("testimonial-form-title").textContent = `Editando depoimento`;
          document.getElementById("test-id").value = t.id;
          document.getElementById("test-portfolio").value = t.portfolio_key;
          document.getElementById("test-service").value = t.service_id ? String(t.service_id) : "";
          document.getElementById("test-client-name").value = t.client_display_name || "";
          document.getElementById("test-quote").value = t.quote_text;
          document.getElementById("test-consent").checked = t.consent_confirmed;
          document.getElementById("test-published").checked = t.is_published;
        });
      });

      container.querySelectorAll(".js-toggle-test").forEach((btn) => {
        btn.addEventListener("click", async () => {
          try {
            const res = await apiFetch("api/admin/testimonials.php", {
              method: "PATCH",
              body: JSON.stringify({ id: Number(btn.dataset.id), is_published: btn.dataset.pub !== "1" }),
            });
            showToast(res.message);
            loadTestimonials();
          } catch (err) {
            showToast(err.message, true);
          }
        });
      });

      container.querySelectorAll(".js-del-test").forEach((btn) => {
        btn.addEventListener("click", async () => {
          if (!window.confirm("Excluir este depoimento?")) return;
          try {
            const res = await apiFetch("api/admin/testimonials.php", {
              method: "DELETE",
              body: JSON.stringify({ id: Number(btn.dataset.id) }),
            });
            showToast(res.message);
            loadTestimonials();
          } catch (err) {
            showToast(err.message, true);
          }
        });
      });
    } catch (err) {
      container.innerHTML = `<div class="empty-state">${escapeHtml(err.message)}</div>`;
    }
  }

  function initTestimonialForm() {
    const form = document.getElementById("testimonial-form");
    const resetBtn = document.getElementById("btn-reset-testimonial-form");

    const reset = () => {
      form?.reset();
      document.getElementById("test-id").value = "";
      document.getElementById("testimonial-form-title").textContent = "Novo Depoimento";
    };

    resetBtn?.addEventListener("click", reset);

    form?.addEventListener("submit", async (e) => {
      e.preventDefault();
      const idVal = document.getElementById("test-id").value;
      const srvVal = document.getElementById("test-service").value;
      try {
        const res = await apiFetch("api/admin/testimonials.php", {
          method: "POST",
          body: JSON.stringify({
            id: idVal ? Number(idVal) : undefined,
            portfolio_key: document.getElementById("test-portfolio").value,
            service_id: srvVal ? Number(srvVal) : null,
            client_display_name: document.getElementById("test-client-name").value,
            quote_text: document.getElementById("test-quote").value,
            consent_confirmed: document.getElementById("test-consent").checked,
            is_published: document.getElementById("test-published").checked,
          }),
        });
        showToast(res.message);
        reset();
        loadTestimonials();
      } catch (err) {
        showToast(err.message, true);
      }
    });
  }

  // SERVIÇOS
  async function loadAdminServices() {
    const container = document.getElementById("admin-services-list");
    if (!container) return;
    container.innerHTML = `<div class="empty-state">Carregando serviços...</div>`;

    try {
      const data = await apiFetch("api/admin/services.php");
      state.services = data.services || [];

      container.innerHTML = state.services
        .map(
          (s) => `
          <div class="item-card">
            <div>
              <strong>${escapeHtml(s.name)}</strong>
              <div class="booking-meta">${escapeHtml(s.category)} • ${s.duration_minutes} min • ${formatCurrency(s.price)}</div>
            </div>
            <div class="booking-actions">
              <span class="status-badge ${s.is_active ? "status-completed" : "status-cancelled"}">
                ${s.is_active ? "Ativo" : "Oculto"}
              </span>
              <button type="button" class="btn btn-ghost btn-sm js-edit-srv" data-id="${s.id}">Editar</button>
              <button type="button" class="btn btn-outline btn-sm js-toggle-srv" data-id="${s.id}" data-active="${s.is_active ? 1 : 0}">
                ${s.is_active ? "Ocultar" : "Ativar"}
              </button>
            </div>
          </div>`
        )
        .join("");

      container.querySelectorAll(".js-edit-srv").forEach((btn) => {
        btn.addEventListener("click", () => {
          const srv = state.services.find((item) => item.id === Number(btn.dataset.id));
          if (!srv) return;
          document.getElementById("service-form-title").textContent = `Editando: ${srv.name}`;
          document.getElementById("srv-id").value = srv.id;
          document.getElementById("srv-name").value = srv.name;
          document.getElementById("srv-category").value = srv.category;
          document.getElementById("srv-badge").value = srv.badge || "";
          document.getElementById("srv-duration").value = String(srv.duration_minutes);
          document.getElementById("srv-price").value = srv.price;
          document.getElementById("srv-description").value = srv.description;
        });
      });

      container.querySelectorAll(".js-toggle-srv").forEach((btn) => {
        btn.addEventListener("click", async () => {
          const id = Number(btn.dataset.id);
          const nextActive = btn.dataset.active !== "1";
          try {
            const res = await apiFetch("api/admin/services.php", {
              method: "PATCH",
              body: JSON.stringify({ id, is_active: nextActive }),
            });
            showToast(res.message);
            loadAdminServices();
          } catch (err) {
            showToast(err.message, true);
          }
        });
      });
    } catch (err) {
      container.innerHTML = `<div class="empty-state">${escapeHtml(err.message)}</div>`;
    }
  }

  function initServiceForm() {
    const form = document.getElementById("service-form");
    const resetBtn = document.getElementById("btn-reset-service-form");

    const resetForm = () => {
      form?.reset();
      document.getElementById("srv-id").value = "";
      document.getElementById("service-form-title").textContent = "Adicionar / Editar Serviço";
    };

    resetBtn?.addEventListener("click", resetForm);

    form?.addEventListener("submit", async (e) => {
      e.preventDefault();
      const idVal = document.getElementById("srv-id").value;
      try {
        const res = await apiFetch("api/admin/services.php", {
          method: "POST",
          body: JSON.stringify({
            id: idVal ? Number(idVal) : undefined,
            name: document.getElementById("srv-name").value,
            category: document.getElementById("srv-category").value,
            badge: document.getElementById("srv-badge").value,
            duration_minutes: Number(document.getElementById("srv-duration").value),
            price: Number(document.getElementById("srv-price").value),
            description: document.getElementById("srv-description").value,
          }),
        });
        showToast(res.message);
        resetForm();
        loadAdminServices();
      } catch (err) {
        showToast(err.message, true);
      }
    });
  }

  // NOTIFICAÇÕES GMAIL
  async function loadGmailStatus() {
    const statusBox = document.getElementById("gmail-status-box");
    const logsBox = document.getElementById("gmail-logs-list");
    const oauthBtn = document.getElementById("btn-gmail-oauth");
    if (!statusBox || !logsBox) return;

    try {
      const data = await apiFetch("api/admin/gmail.php");
      const cfg = data.config;

      if (oauthBtn) {
        oauthBtn.style.display = cfg.oauth_ready ? "inline-flex" : "none";
      }

      statusBox.innerHTML = `
        <div class="item-card">
          <div>
            <strong>Status: ${cfg.configured ? "Configurada" : "Pendente de configuração no .env"}</strong>
            <div class="booking-meta">
              Remetente: ${escapeHtml(cfg.sender_email || "não definido")} • Destino: ${escapeHtml(cfg.recipient_email || "não definido")}
            </div>
            ${
              cfg.missing_keys.length
                ? `<div class="booking-meta">Variáveis pendentes no .env: <code>${escapeHtml(cfg.missing_keys.join(", "))}</code></div>`
                : ""
            }
          </div>
          <span class="status-badge ${cfg.configured ? "status-completed" : "status-cancelled"}">
            ${cfg.configured ? "Ativa" : "Inativa"}
          </span>
        </div>
      `;

      if (!data.logs.length) {
        logsBox.innerHTML = `<div class="empty-state">Nenhuma notificação registrada ainda.</div>`;
        return;
      }

      logsBox.innerHTML = data.logs
        .map((l) => {
          const badgeCls = l.status === "sent" ? "status-completed" : l.status === "skipped" ? "status-block" : "status-cancelled";
          return `
            <div class="item-card">
              <div>
                <strong>${escapeHtml(l.event_type)}</strong>
                <div class="booking-meta">Para: ${escapeHtml(l.recipient_email)} • ${escapeHtml(l.created_at)}</div>
                ${l.error_message ? `<div class="booking-meta">${escapeHtml(l.error_message)}</div>` : ""}
              </div>
              <span class="status-badge ${badgeCls}">${escapeHtml(l.status)}</span>
            </div>
          `;
        })
        .join("");
    } catch (err) {
      statusBox.innerHTML = `<div class="empty-state">${escapeHtml(err.message)}</div>`;
    }
  }

  function initGmailControls() {
    document.getElementById("btn-gmail-test")?.addEventListener("click", async () => {
      try {
        const res = await apiFetch("api/admin/gmail.php", {
          method: "POST",
          body: JSON.stringify({ action: "send_test" }),
        });
        showToast(res.message);
        loadGmailStatus();
      } catch (err) {
        showToast(err.message, true);
        loadGmailStatus();
      }
    });
  }

  function initDashboardAndAgendaControls() {
    const monthPicker = document.getElementById("dashboard-month-picker");
    monthPicker?.addEventListener("change", () => {
      if (monthPicker.value) {
        state.dashboardMonth = monthPicker.value;
        loadDashboard();
      }
    });
    document.getElementById("btn-refresh-dashboard")?.addEventListener("click", loadDashboard);

    const dateInput = document.getElementById("agenda-date-picker");
    document.querySelectorAll(".switch-btn").forEach((btn) => {
      btn.addEventListener("click", () => {
        state.view = btn.dataset.view;
        document.querySelectorAll(".switch-btn").forEach((b) => b.classList.toggle("is-active", b === btn));
        loadAgenda();
      });
    });

    dateInput?.addEventListener("change", () => {
      if (dateInput.value) {
        state.date = dateInput.value;
        loadAgenda();
      }
    });

    document.getElementById("btn-prev-date")?.addEventListener("click", () => {
      state.date = shiftDate(state.date, state.view === "week" ? -7 : -1);
      if (dateInput) dateInput.value = state.date;
      loadAgenda();
    });

    document.getElementById("btn-next-date")?.addEventListener("click", () => {
      state.date = shiftDate(state.date, state.view === "week" ? 7 : 1);
      if (dateInput) dateInput.value = state.date;
      loadAgenda();
    });

    document.getElementById("btn-today-date")?.addEventListener("click", () => {
      state.date = bootstrap.today;
      if (dateInput) dateInput.value = state.date;
      loadAgenda();
    });
  }

  // FINANCEIRO & PIX EFÍ
  async function loadFinanceTab() {
    const configBox = document.getElementById("efi-config-box");
    const paymentsBox = document.getElementById("finance-payments-list");
    const eventsBox = document.getElementById("finance-events-list");
    const webhookInput = document.getElementById("efi-webhook-url");
    if (!configBox || !paymentsBox || !eventsBox) return;

    paymentsBox.innerHTML = `<div class="empty-state">Carregando movimentações financeiras...</div>`;

    const month = document.getElementById("finance-month-filter")?.value || "";
    const role = document.getElementById("finance-role-filter")?.value || "";
    const status = document.getElementById("finance-status-filter")?.value || "";

    try {
      const qs = new URLSearchParams({ month, role, status }).toString();
      const data = await apiFetch(`api/admin/payments.php?${qs}`);
      const cfg = data.efi_config;

      if (webhookInput && !webhookInput.value && data.suggested_webhook_url) {
        webhookInput.value = data.suggested_webhook_url;
      }

      configBox.innerHTML = `
        <div class="item-card">
          <div>
            <strong>Ambiente Efí: ${escapeHtml(cfg.env === "production" ? "Produção" : "Homologação (Sandbox)")}</strong>
            <div class="booking-meta">
              Sinal obrigatório: 20% Pix • Expiração padrão: ${cfg.expiration_minutes} min • Skip-mTLS: ${cfg.webhook_skip_mtls ? "Sim (HMAC obrigatório)" : "Não (mTLS estrito)"}
            </div>
            ${
              cfg.missing_keys && cfg.missing_keys.length
                ? `<div class="booking-meta">Pendente no .env: <code>${escapeHtml(cfg.missing_keys.join(", "))}</code></div>`
                : `<div class="booking-meta">Credenciais e certificado prontos para operação.</div>`
            }
          </div>
          <span class="status-badge ${cfg.configured ? "status-completed" : "status-awaiting"}">
            ${cfg.configured ? "Configurada" : "Configuração pendente"}
          </span>
        </div>
      `;

      const payments = data.payments || [];
      if (!payments.length) {
        paymentsBox.innerHTML = `<div class="empty-state">Nenhum registro financeiro para este filtro.</div>`;
      } else {
        paymentsBox.innerHTML = payments
          .map((p) => {
            const roleBadge = p.payment_role === "deposit" ? depositBadgeInfo(p.status) : balanceBadgeInfo(p.status);
            const txInfo = p.txid ? `<span class="code-chip">txid: ${escapeHtml(p.txid)}</span>` : "";
            const e2eInfo = p.end_to_end_id ? `<span class="code-chip">e2e: ${escapeHtml(p.end_to_end_id)}</span>` : "";
            const refInfo = p.transaction_ref ? `<span class="code-chip">ref: ${escapeHtml(p.transaction_ref)}</span>` : "";
            const paidInfo = p.paid_at
              ? ` • Pago em ${escapeHtml(formatDateTimeBr(p.paid_at))}${p.confirmed_by_username ? ` por ${escapeHtml(p.confirmed_by_username)}` : ""}`
              : "";

            let btns = "";
            if (p.payment_role === "deposit" && p.status === "pending") {
              btns = `
                <button type="button" class="btn btn-outline btn-sm js-fin-reconcile" data-id="${p.booking_id}">
                  Consultar na Efí
                </button>`;
            } else if (p.deposit_status === "paid" && p.balance_due > 0 && p.booking_status !== "cancelled") {
              btns = `
                <button type="button" class="btn btn-primary btn-sm js-fin-balance"
                  data-id="${p.booking_id}"
                  data-client="${escapeHtml(p.client_name)}"
                  data-total="${p.booking_total_price}"
                  data-deposit="${p.deposit_amount}"
                  data-remaining="${p.remaining_amount}"
                  data-balance-paid="${p.balance_paid_amount}"
                  data-balance-due="${p.balance_due}">
                  Registrar pagamento do saldo
                </button>`;
            }

            return `
              <div class="item-card">
                <div style="flex:1;min-width:240px;">
                  <strong>${escapeHtml(p.role_label)} — ${escapeHtml(p.client_name)} (${escapeHtml(p.booking_code)}) • ${formatCurrency(p.amount)}</strong>
                  <div class="booking-meta">
                    ${formatDateBr(p.booking_date)} ${p.start_time}–${p.end_time} • ${escapeHtml(p.payment_method_label)}${paidInfo}
                  </div>
                  <div class="booking-meta">
                    Reserva total: ${formatCurrency(p.booking_total_price)} • Sinal 20%: ${formatCurrency(p.deposit_amount)} • Saldo devido: ${formatCurrency(p.balance_due)}
                  </div>
                  ${txInfo || e2eInfo || refInfo ? `<div class="booking-meta" style="margin-top:0.25rem;">${txInfo} ${e2eInfo} ${refInfo}</div>` : ""}
                  ${p.notes ? `<div class="booking-meta">${escapeHtml(p.notes)}</div>` : ""}
                </div>
                <div class="booking-actions">
                  <span class="status-badge ${roleBadge.cls}">${roleBadge.label}</span>
                  ${btns}
                </div>
              </div>
            `;
          })
          .join("");

        paymentsBox.querySelectorAll(".js-fin-reconcile").forEach((btn) => {
          btn.addEventListener("click", () => handleReconcileEfi(Number(btn.dataset.id)));
        });
        paymentsBox.querySelectorAll(".js-fin-balance").forEach((btn) => {
          btn.addEventListener("click", () => openBalanceModal(btn.dataset));
        });
      }

      const events = data.events || [];
      if (!events.length) {
        eventsBox.innerHTML = `<div class="empty-state">Nenhum evento financeiro registrado ainda.</div>`;
      } else {
        eventsBox.innerHTML = events
          .map((ev) => {
            const transition = ev.previous_status || ev.new_status
              ? ` (${escapeHtml(ev.previous_status || "-")} → ${escapeHtml(ev.new_status || "-")})`
              : "";
            return `
              <div class="item-card">
                <div>
                  <strong>${escapeHtml(ev.event_type)}${transition}</strong>
                  <div class="booking-meta">
                    Origem: <strong>${escapeHtml(String(ev.source || "").toUpperCase())}</strong>
                    ${ev.actor_username ? ` (${escapeHtml(ev.actor_username)})` : ""}
                    ${ev.booking_code ? ` • Reserva ${escapeHtml(ev.booking_code)}` : ""}
                    • ${escapeHtml(ev.created_at)}
                  </div>
                  ${ev.details ? `<div class="booking-meta">${escapeHtml(ev.details)}</div>` : ""}
                </div>
                ${ev.amount_ref !== null ? `<span class="status-badge status-confirmed">${formatCurrency(ev.amount_ref)}</span>` : ""}
              </div>
            `;
          })
          .join("");
      }
    } catch (err) {
      paymentsBox.innerHTML = `<div class="empty-state">${escapeHtml(err.message)}</div>`;
    }
  }

  function initFinanceControls() {
    document.getElementById("btn-refresh-finance")?.addEventListener("click", loadFinanceTab);
    document.getElementById("finance-month-filter")?.addEventListener("change", loadFinanceTab);
    document.getElementById("finance-role-filter")?.addEventListener("change", loadFinanceTab);
    document.getElementById("finance-status-filter")?.addEventListener("change", loadFinanceTab);

    document.getElementById("efi-webhook-form")?.addEventListener("submit", async (e) => {
      e.preventDefault();
      try {
        const res = await apiFetch("api/admin/payments.php", {
          method: "POST",
          body: JSON.stringify({
            action: "configure_webhook_efi",
            webhook_base_url: document.getElementById("efi-webhook-url").value,
          }),
        });
        showToast(res.message);
        loadFinanceTab();
      } catch (err) {
        showToast(err.message, true);
      }
    });
  }

  document.addEventListener("DOMContentLoaded", () => {
    initTabs();
    initDashboardAndAgendaControls();
    initPaymentModal();
    initFinanceControls();
    initBlocksForm();
    initCampaignForm();
    initTestimonialForm();
    initServiceForm();
    initGmailControls();
    loadDashboard();
  });
})();
