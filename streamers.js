const STREAMER_REFRESH_MS = 30000;
const grid = document.getElementById("streamer-grid");
const note = document.getElementById("streamer-note");
const liveCount = document.getElementById("live-count");
const creatorCount = document.getElementById("creator-count");
let currentFilter = "all";
let latestStreamers = [];

function twitchUrl(login) {
  return `https://www.twitch.tv/${login}`;
}

function renderStreamers(streamers) {
  latestStreamers = streamers;
  const visible = streamers.filter((streamer) => currentFilter === "all" || streamer.live);
  const live = streamers.filter((streamer) => streamer.live).length;

  liveCount.textContent = String(live);
  creatorCount.textContent = String(streamers.length);

  if (!visible.length) {
    grid.innerHTML = `<p class="empty-state">No streamers are live right now.</p>`;
    return;
  }

  grid.innerHTML = visible
    .map((streamer) => {
      const status = streamer.live ? "Live" : "Offline";
      const details = streamer.live
        ? `${streamer.viewers || 0} watching${streamer.game ? ` · ${streamer.game}` : ""}`
        : "Offline on Twitch";
      const title = streamer.live && streamer.title ? `<p class="streamer-title">${escapeHtml(streamer.title)}</p>` : "";
      return `
        <article class="streamer-card ${streamer.live ? "is-live" : ""}">
          <div class="server-top">
            <span class="status ${streamer.live ? "online" : "offline"}">${status}</span>
            <span class="streamer-login">@${escapeHtml(streamer.login)}</span>
          </div>
          <h3>${escapeHtml(streamer.name)}</h3>
          <p>${escapeHtml(details)}</p>
          ${title}
          <a class="btn ${streamer.live ? "btn-red" : "btn-ghost"}" href="${twitchUrl(streamer.login)}" target="_blank" rel="noopener noreferrer">
            ${streamer.live ? "Watch live" : "Open Twitch"}
          </a>
        </article>
      `;
    })
    .join("");
}

function escapeHtml(value) {
  return String(value)
    .replaceAll("&", "&amp;")
    .replaceAll("<", "&lt;")
    .replaceAll(">", "&gt;")
    .replaceAll('"', "&quot;");
}

async function loadStreamers() {
  try {
    const response = await fetch("/api/streamers", { cache: "no-store" });
    if (!response.ok) throw new Error(`Streamer request failed: ${response.status}`);
    const payload = await response.json();
    renderStreamers(payload.streamers || []);
    const stamp = payload.updatedAt ? new Date(payload.updatedAt) : new Date();
    note.textContent = `Last updated ${stamp.toLocaleTimeString([], { hour: "numeric", minute: "2-digit", second: "2-digit" })}`;
  } catch (error) {
    note.textContent = "Live Twitch status needs the local site server. Run start.bat, then refresh this page.";
  }
}

document.querySelectorAll(".filter-btn").forEach((button) => {
  button.addEventListener("click", () => {
    currentFilter = button.getAttribute("data-filter") || "all";
    document.querySelectorAll(".filter-btn").forEach((item) => {
      item.classList.toggle("is-active", item === button);
      item.classList.toggle("btn-red", item === button);
      item.classList.toggle("btn-ghost", item !== button);
    });
    renderStreamers(latestStreamers);
  });
});

loadStreamers();
setInterval(loadStreamers, STREAMER_REFRESH_MS);
