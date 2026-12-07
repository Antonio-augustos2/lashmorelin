(() => {
  const cfg = window.__HELENA_SEASONAL__;
  if (!cfg || !cfg.animationsEnabled || cfg.intensity === "off") return;

  const prefersReduced =
    typeof window.matchMedia === "function" &&
    window.matchMedia("(prefers-reduced-motion: reduce)").matches;
  if (prefersReduced) return;

  const layer = document.getElementById("seasonal-fx-layer");
  if (!layer) return;

  const isMobile = window.innerWidth < 768;
  let activeTimers = [];
  let isCleaned = false;

  function clearTimers() {
    activeTimers.forEach((id) => window.clearTimeout(id));
    activeTimers = [];
  }

  function clearLayer() {
    clearTimers();
    while (layer.firstChild) {
      layer.removeChild(layer.firstChild);
    }
  }

  function cloneFromTemplate(templateId) {
    const tpl = document.getElementById(templateId);
    if (!tpl || !tpl.content || !tpl.content.firstElementChild) return null;
    return tpl.content.firstElementChild.cloneNode(true);
  }

  function spawnAmbientMotes(templateId, colorList, countDesktop, countMobile, maxOpacity) {
    const count = isMobile ? countMobile : countDesktop;
    for (let i = 0; i < count; i++) {
      const svg = cloneFromTemplate(templateId);
      if (!svg) continue;

      const wrap = document.createElement("span");
      wrap.className = "season-ambient-mote";
      wrap.style.left = `${8 + ((i * 17) % 84)}%`;
      wrap.style.top = `${14 + ((i * 23) % 72)}%`;
      wrap.style.color = colorList[i % colorList.length];
      wrap.style.setProperty("--mote-dur", `${8 + (i % 4) * 2}s`);
      wrap.style.setProperty("--mote-delay", `-${(i * 1.4).toFixed(1)}s`);
      wrap.style.setProperty("--mote-dx", `${(i % 2 === 0 ? 1 : -1) * (10 + (i % 3) * 6)}px`);
      wrap.style.setProperty("--mote-dy", `${-16 - (i % 3) * 8}px`);
      wrap.style.setProperty("--mote-max-op", String(maxOpacity));

      wrap.appendChild(svg);
      layer.appendChild(wrap);
    }
  }

  // NATAL: Neve em 2 camadas + estrelas sutis
  function startChristmas() {
    const baseCount = cfg.intensity === "low" ? 7 : 14;
    const count = isMobile ? Math.max(4, Math.floor(baseCount / 2)) : baseCount;

    for (let i = 0; i < count; i++) {
      const svg = cloneFromTemplate("tpl-seasonal-particle");
      if (!svg) continue;

      const wrap = document.createElement("span");
      const isFar = i % 3 === 0;
      wrap.className = `season-flake-wrap ${isFar ? "is-far" : ""}`;
      const size = isMobile ? (isFar ? 12 : 16) : (isFar ? 14 : 18 + (i % 3) * 4);
      svg.setAttribute("width", String(size));
      svg.setAttribute("height", String(size));

      const leftPct = Math.round(((i + 0.5) / count) * 94 + (i % 2 === 0 ? 2 : -1));
      const dur = (isFar ? 18 : 13) + (i % 4) * 2;
      const delay = ((i * 1.35) % 10).toFixed(2);
      const sway = (i % 2 === 0 ? 1 : -1) * (14 + (i % 3) * 7);
      const opacity = cfg.intensity === "low" ? "0.52" : isFar ? "0.48" : "0.78";

      wrap.style.left = `${leftPct}%`;
      wrap.style.color = i % 5 === 0 ? "#9E1B2B" : "#FFFFFF";
      wrap.style.setProperty("--fall-dur", `${dur}s`);
      wrap.style.setProperty("--fall-delay", `-${delay}s`);
      wrap.style.setProperty("--sway-x", `${sway}px`);
      wrap.style.setProperty("--flake-opacity", opacity);

      wrap.appendChild(svg);
      layer.appendChild(wrap);
    }

    spawnAmbientMotes("tpl-seasonal-mote", ["#9E1B2B", "#161316"], cfg.intensity === "low" ? 4 : 6, 3, 0.35);
  }

  // PÁSCOA: Pétalas suaves azuis/laranjas + coelho articulado ocasional
  function startEaster() {
    spawnAmbientMotes(
      "tpl-seasonal-petal",
      ["#2F649C", "#E07A38", "#7EA8D8"],
      cfg.intensity === "low" ? 5 : 8,
      4,
      0.48
    );

    if (isMobile && cfg.intensity === "low") return;

    const runPass = () => {
      if (isCleaned || document.hidden) return;
      const svg = cloneFromTemplate("tpl-seasonal-traveler");
      if (!svg) return;

      const runner = document.createElement("div");
      runner.className = "season-bunny-runner";
      runner.appendChild(svg);
      layer.appendChild(runner);

      runner.addEventListener(
        "animationend",
        () => {
          runner.remove();
          const nextWait = (cfg.intensity === "low" ? 25000 : 17000) + Math.random() * 5000;
          activeTimers.push(window.setTimeout(runPass, nextWait));
        },
        { once: true }
      );
    };

    activeTimers.push(window.setTimeout(runPass, 900));
  }

  function scheduleEasterTravelerOnly() {
    if (isCleaned || document.hidden || (isMobile && cfg.intensity === "low")) return;
    if (layer.querySelector(".season-bunny-runner")) return;
    activeTimers.push(window.setTimeout(() => {
      if (isCleaned || document.hidden || layer.querySelector(".season-bunny-runner")) return;
      const svg = cloneFromTemplate("tpl-seasonal-traveler");
      if (!svg) return;
      const runner = document.createElement("div");
      runner.className = "season-bunny-runner";
      runner.appendChild(svg);
      layer.appendChild(runner);
      runner.addEventListener("animationend", () => {
        runner.remove();
        activeTimers.push(window.setTimeout(scheduleEasterTravelerOnly, 17000));
      }, { once: true });
    }, 1000));
  }

  // HALLOWEEN: Brilhos dourados/laranjas contínuos + morcegos batendo asas
  function startHalloween() {
    spawnAmbientMotes(
      "tpl-seasonal-mote",
      ["#D4AF37", "#D96B27"],
      cfg.intensity === "low" ? 5 : 9,
      4,
      0.5
    );
    scheduleHalloweenWave(700);
  }

  function scheduleHalloweenWave(initialDelay = 15000) {
    if (isCleaned || document.hidden) return;
    const batchCount = isMobile ? 1 : cfg.intensity === "low" ? 2 : 3;

    const runWave = () => {
      if (isCleaned || document.hidden) return;

      for (let i = 0; i < batchCount; i++) {
        const launchTimer = window.setTimeout(() => {
          if (isCleaned || document.hidden) return;
          const svg = cloneFromTemplate("tpl-seasonal-traveler");
          if (!svg) return;

          const flyer = document.createElement("div");
          flyer.className = "season-bat-flyer";
          flyer.style.setProperty("--bat-top", `${5.2 + i * 2.4}rem`);
          flyer.style.setProperty("--bat-dur", `${(8.5 + i * 0.9).toFixed(1)}s`);
          flyer.appendChild(svg);
          layer.appendChild(flyer);

          flyer.addEventListener(
            "animationend",
            () => {
              flyer.remove();
            },
            { once: true }
          );
        }, i * 1150);

        activeTimers.push(launchTimer);
      }

      const nextWaveDelay = (cfg.intensity === "low" ? 22000 : 15000) + Math.random() * 4500;
      activeTimers.push(window.setTimeout(runWave, nextWaveDelay));
    };

    activeTimers.push(window.setTimeout(runWave, initialDelay));
  }

  function startSeasonFx() {
    if (cfg.season === "christmas") startChristmas();
    if (cfg.season === "easter") startEaster();
    if (cfg.season === "halloween") startHalloween();
  }

  document.addEventListener("visibilitychange", () => {
    if (document.hidden) {
      layer.setAttribute("data-seasonal-paused", "true");
      clearTimers();
    } else {
      layer.removeAttribute("data-seasonal-paused");
      if (cfg.season === "easter") scheduleEasterTravelerOnly();
      if (cfg.season === "halloween" && !layer.querySelector(".season-bat-flyer")) {
        scheduleHalloweenWave(1000);
      }
    }
  });

  window.addEventListener("pagehide", () => {
    isCleaned = true;
    clearLayer();
  });

  if (document.readyState === "loading") {
    document.addEventListener("DOMContentLoaded", startSeasonFx, { once: true });
  } else {
    startSeasonFx();
  }
})();
