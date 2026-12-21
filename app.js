const REFRESH_MS = 15000;
const TWITCH_REFRESH_MS = 30000;

const els = {
  note: document.getElementById("refresh-note"),
  navToggle: document.querySelector(".nav-toggle"),
  nav: document.getElementById("site-nav"),
  twitchBar: document.getElementById("messer-twitch"),
};

function setText(root, field, value) {
  const node = root.querySelector(`[data-field="${field}"]`);
  if (node) node.textContent = value;
}

function renderServer(server) {
  const card = document.querySelector(`[data-server="${server.id}"]`);
  if (!card) return;

  const status = card.querySelector('[data-field="status"]');
  const fill = card.querySelector('[data-field="fill"]');
  const online = Boolean(server.online);
  const clients = Number(server.clients || 0);
  const max = Number(server.maxClients || 0);
  const pct = max > 0 ? Math.min(100, Math.round((clients / max) * 100)) : 0;

  status.textContent = online ? "Online" : "Offline";
  status.classList.toggle("online", online);
  status.classList.toggle("offline", !online);
  setText(card, "clients", online ? String(clients) : "—");
  setText(card, "max", max ? String(max) : "—");
  fill.style.width = online ? `${pct}%` : "0%";
}

function renderNetwork(payload) {
  const servers = payload.servers || [];
  const onlineServers = servers.filter((server) => server.online);
  const players = onlineServers.reduce((sum, server) => sum + Number(server.clients || 0), 0);

  document.querySelector('[data-network="players"]').textContent = String(players);
  document.querySelector('[data-network="online"]').textContent = `${onlineServers.length}/${servers.length || 3}`;

  servers.forEach(renderServer);

  const stamp = payload.updatedAt ? new Date(payload.updatedAt) : new Date();
  els.note.textContent = `Last updated ${stamp.toLocaleTimeString([], { hour: "numeric", minute: "2-digit", second: "2-digit" })}`;
}

async function loadStats() {
  try {
    const response = await fetch("/api/stats", { cache: "no-store" });
    if (!response.ok) throw new Error(`Stats request failed: ${response.status}`);
    const payload = await response.json();
    renderNetwork(payload);
  } catch (error) {
    els.note.textContent = "Live stats need the local site server. Run start.bat, then refresh this page.";
    document.querySelectorAll(".status").forEach((status) => {
      status.textContent = "Unavailable";
      status.classList.remove("online");
      status.classList.add("offline");
    });
  }
}

els.navToggle?.addEventListener("click", () => {
  const open = els.nav.classList.toggle("open");
  els.navToggle.setAttribute("aria-expanded", String(open));
});

els.nav?.querySelectorAll("a").forEach((link) => {
  link.addEventListener("click", () => {
    els.nav.classList.remove("open");
    els.navToggle?.setAttribute("aria-expanded", "false");
  });
});

document.querySelectorAll(".copy-btn").forEach((button) => {
  button.addEventListener("click", async () => {
    const value = button.getAttribute("data-copy") || "";
    try {
      await navigator.clipboard.writeText(value);
      const original = button.textContent;
      button.textContent = "Copied";
      setTimeout(() => {
        button.textContent = original;
      }, 1400);
    } catch (error) {
      button.textContent = "Copy failed";
    }
  });
});

function renderMesserTwitch(payload) {
  if (!els.twitchBar) return;

  const live = Boolean(payload.live);
  const state = els.twitchBar.querySelector('[data-messer="state"]');
  const detail = els.twitchBar.querySelector('[data-messer="detail"]');
  const cta = els.twitchBar.querySelector(".twitch-cta");

  els.twitchBar.classList.toggle("is-live", live);
  els.twitchBar.classList.toggle("is-offline", !live);
  if (state) state.textContent = live ? "Live now" : "Offline";
  if (detail) {
    detail.textContent = live
      ? `${payload.viewers || 0} watching${payload.title ? ` · ${payload.title}` : ""}`
      : "twitch.tv/officermesser";
  }
  if (cta) cta.textContent = live ? "Watch live" : "Open Twitch";
}

async function loadMesserTwitch() {
  if (!els.twitchBar) return;

  try {
    const response = await fetch("/api/messer", { cache: "no-store" });
    if (!response.ok) throw new Error(`Twitch request failed: ${response.status}`);
    renderMesserTwitch(await response.json());
  } catch (error) {
    els.twitchBar.classList.remove("is-live");
    els.twitchBar.classList.add("is-offline");
    const state = els.twitchBar.querySelector('[data-messer="state"]');
    const detail = els.twitchBar.querySelector('[data-messer="detail"]');
    if (state) state.textContent = "Twitch";
    if (detail) detail.textContent = "twitch.tv/officermesser";
  }
}

if (els.note) {
  loadStats();
  setInterval(loadStats, REFRESH_MS);
}

if (els.twitchBar) {
  loadMesserTwitch();
  setInterval(loadMesserTwitch, TWITCH_REFRESH_MS);
}
