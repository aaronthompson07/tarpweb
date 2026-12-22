const PING_URL = "/qa/api/ping.php";
const DOWNLOAD_URL = "/qa/api/download.php";
const UPLOAD_URL = "/qa/api/upload.php";
const SAVE_URL = "/qa/api/save.php";
const ATTACH_URL = "/qa/api/attach.php";
const PING_COUNT = 8;
const TEST_MS = 8000;
const DOWNLOAD_STREAMS = 3;
const UPLOAD_STREAMS = 2;
const DOWNLOAD_SIZE = 2 * 1024 * 1024;
const UPLOAD_SIZE = 1024 * 1024;

const goBtn = document.getElementById("qa-go");
const goLabel = document.getElementById("qa-go-label");
const statusEl = document.getElementById("qa-status");
const shareEl = document.getElementById("qa-share");
const linkEl = document.getElementById("qa-link");
const copyBtn = document.getElementById("qa-copy");
const ring = document.querySelector(".qa-go-ring");
const deviceCopyBtn = document.getElementById("qa-device-copy");
const deviceText = document.getElementById("qa-device-text");
const attachEl = document.getElementById("qa-attach");
const attachBtn = document.getElementById("qa-attach-save");
const dxdiagFile = document.getElementById("qa-dxdiag-file");
const helperLink = document.getElementById("qa-dxdiag-helper");

const urlId = String(new URLSearchParams(window.location.search).get("id") || "").toLowerCase();
let currentResultId = /^[a-f0-9]{12}$/.test(urlId) ? urlId : "";
let running = false;
let attaching = false;
let progressTimer = 0;
let collectedDeviceInfo = "";

function sleep(ms) {
  return new Promise((resolve) => setTimeout(resolve, ms));
}

function median(values) {
  const sorted = values.filter((value) => Number.isFinite(value)).sort((a, b) => a - b);
  if (!sorted.length) return 0;
  const mid = Math.floor(sorted.length / 2);
  return sorted.length % 2 ? sorted[mid] : (sorted[mid - 1] + sorted[mid]) / 2;
}

function jitter(values) {
  const usable = values.filter((value) => Number.isFinite(value) && value > 0);
  if (usable.length < 2) return 0;
  const avg = usable.reduce((sum, value) => sum + value, 0) / usable.length;
  return usable.reduce((sum, value) => sum + Math.abs(value - avg), 0) / usable.length;
}

function formatMs(value) {
  if (!value) return "—";
  return `${value >= 100 ? Math.round(value) : value.toFixed(1)} ms`;
}

function formatMbps(value) {
  if (!value) return "—";
  const decimals = value >= 100 ? 0 : value >= 10 ? 1 : 2;
  return `${value.toFixed(decimals)} Mbps`;
}

function setMetric(id, text) {
  const node = document.querySelector(`[data-qa="${id}"]`);
  if (node) node.textContent = text;
}

function setStatus(text, isError = false) {
  statusEl.textContent = text;
  statusEl.classList.toggle("is-error", isError);
}

function setProgress(percent) {
  if (ring) ring.style.setProperty("--p", String(Math.max(0, Math.min(100, percent))));
}

function bytesToMbps(bytes, ms) {
  if (ms <= 0) return 0;
  return (bytes * 8) / (ms / 1000) / 1e6;
}

function randomPayload(size) {
  const bytes = new Uint8Array(size);
  const block = new Uint8Array(65536);
  crypto.getRandomValues(block);
  for (let offset = 0; offset < size; offset += block.length) {
    bytes.set(block.subarray(0, Math.min(block.length, size - offset)), offset);
  }
  return bytes;
}

async function pingOnce(timeoutMs = 4000) {
  const controller = new AbortController();
  const timer = setTimeout(() => controller.abort(), timeoutMs);
  const start = performance.now();
  try {
    await fetch(`${PING_URL}?t=${start}`, { cache: "no-store", signal: controller.signal });
    return performance.now() - start;
  } finally {
    clearTimeout(timer);
  }
}

async function measurePing() {
  const samples = [];
  for (let i = 0; i < PING_COUNT; i += 1) {
    setStatus(`Pinging… ${i + 1}/${PING_COUNT}`);
    try {
      samples.push(await pingOnce());
    } catch (error) {
      samples.push(NaN);
    }
    setProgress(((i + 1) / PING_COUNT) * 12);
  }
  const usable = samples.slice(1);
  return {
    pingMs: median(usable),
    jitterMs: jitter(usable),
  };
}

async function loadedPings(flag, bucket) {
  while (flag.active) {
    try {
      bucket.push(await pingOnce(2500));
    } catch (error) {
      bucket.push(NaN);
    }
    if (flag.active) await sleep(180);
  }
}

async function downloadOnce(signal) {
  const response = await fetch(`${DOWNLOAD_URL}?size=${DOWNLOAD_SIZE}&r=${Math.random()}`, {
    cache: "no-store",
    signal,
  });
  if (!response.ok || !response.body) throw new Error("Download failed");
  const reader = response.body.getReader();
  let bytes = 0;
  while (!signal.aborted) {
    const { done, value } = await reader.read();
    if (done) break;
    bytes += value.byteLength;
  }
  try {
    await reader.cancel();
  } catch (error) {
    // The stream may already be closed.
  }
  return bytes;
}

function uploadOnce(payload, signal) {
  return new Promise((resolve, reject) => {
    const xhr = new XMLHttpRequest();
    let loaded = 0;
    xhr.open("POST", UPLOAD_URL);
    xhr.setRequestHeader("Content-Type", "application/octet-stream");
    const onAbort = () => {
      xhr.abort();
      resolve(loaded);
    };
    signal.addEventListener("abort", onAbort, { once: true });
    xhr.upload.onprogress = (event) => {
      loaded = event.loaded;
    };
    xhr.onload = () => {
      signal.removeEventListener("abort", onAbort);
      resolve(payload.byteLength);
    };
    xhr.onerror = () => {
      signal.removeEventListener("abort", onAbort);
      reject(new Error("Upload failed"));
    };
    xhr.send(payload);
  });
}

async function measureTransfer(kind) {
  const controller = new AbortController();
  const flag = { active: true };
  const latency = [];
  const streams = kind === "download" ? DOWNLOAD_STREAMS : UPLOAD_STREAMS;
  const payload = kind === "upload" ? randomPayload(UPLOAD_SIZE) : null;
  let bytes = 0;
  const start = performance.now();
  const pingTask = loadedPings(flag, latency);

  const workers = Array.from({ length: streams }, async () => {
    while (performance.now() - start < TEST_MS && !controller.signal.aborted) {
      try {
        const received = kind === "download"
          ? await downloadOnce(controller.signal)
          : await uploadOnce(payload, controller.signal);
        bytes += received;
      } catch (error) {
        if (controller.signal.aborted) return;
        await sleep(120);
      }
    }
  });

  const tick = setInterval(() => {
    const elapsed = performance.now() - start;
    const speed = bytesToMbps(bytes, elapsed);
    goLabel.textContent = formatMbps(speed).replace(" Mbps", "");
    const base = kind === "download" ? 12 : 56;
    setProgress(base + Math.min(44, (elapsed / TEST_MS) * 44));
    setStatus(`${kind === "download" ? "Downloading" : "Uploading"}… ${formatMbps(speed)}`);
  }, 180);

  await Promise.race([
    Promise.all(workers),
    sleep(TEST_MS + 400),
  ]);
  controller.abort();
  flag.active = false;
  clearInterval(tick);
  await pingTask.catch(() => undefined);

  const elapsed = Math.max(1, performance.now() - start);
  if (bytes < 32000) {
    throw new Error(`${kind} did not transfer enough data.`);
  }
  return {
    mbps: bytesToMbps(bytes, elapsed),
    latencyMs: median(latency),
  };
}

async function saveResult(result) {
  const response = await fetch(SAVE_URL, {
    method: "POST",
    headers: { "Content-Type": "application/json", Accept: "application/json" },
    cache: "no-store",
    body: JSON.stringify(result),
  });
  const payload = await response.json().catch(() => ({}));
  const id = String(payload.id || "").toLowerCase();
  if (!response.ok || !/^[a-f0-9]{12}$/.test(id)) {
    throw new Error(payload.error || "The result could not be saved.");
  }
  payload.id = id;
  payload.url = payload.url || `${window.location.origin}/qa/?id=${id}`;
  return payload;
}

async function copyText(value) {
  if (navigator.clipboard?.writeText) {
    await navigator.clipboard.writeText(value);
    return;
  }
  const field = document.createElement("textarea");
  field.value = value;
  field.setAttribute("readonly", "readonly");
  document.body.appendChild(field);
  field.select();
  document.execCommand("copy");
  field.remove();
}

async function runTest() {
  if (running) return;
  running = true;
  goBtn.disabled = true;
  goBtn.classList.add("is-running");
  setMetric("ping", "—");
  setMetric("jitter", "—");
  setMetric("download", "—");
  setMetric("downloadLatency", "—");
  setMetric("upload", "—");
  setMetric("uploadLatency", "—");
  setProgress(0);

  try {
    goLabel.textContent = "…";
    const idle = await measurePing();
    setMetric("ping", formatMs(idle.pingMs));
    setMetric("jitter", formatMs(idle.jitterMs));

    const down = await measureTransfer("download");
    setMetric("download", formatMbps(down.mbps));
    setMetric("downloadLatency", formatMs(down.latencyMs));

    const up = await measureTransfer("upload");
    setMetric("upload", formatMbps(up.mbps));
    setMetric("uploadLatency", formatMs(up.latencyMs));
    setProgress(100);

    const result = {
      id: currentResultId,
      pingMs: idle.pingMs,
      jitterMs: idle.jitterMs,
      downloadMbps: down.mbps,
      uploadMbps: up.mbps,
      downloadLatencyMs: down.latencyMs,
      uploadLatencyMs: up.latencyMs,
    };
    if (collectedDeviceInfo) {
      result.deviceInfo = collectedDeviceInfo;
    }

    try {
      const saved = await saveResult(result);
      const url = saved.url || `${window.location.origin}/qa/?id=${saved.id}`;
      currentResultId = saved.id;
      if (linkEl) linkEl.value = url;
      if (shareEl) {
        shareEl.hidden = false;
        shareEl.classList.add("is-ready");
      }
      if (attachEl) attachEl.hidden = false;
      if (attachBtn) attachBtn.disabled = false;
      if (helperLink) helperLink.href = `/qa/tarp-dxdiag-cmd.php?id=${saved.id}`;
      history.replaceState({}, "", `/qa/?id=${saved.id}`);
      setStatus("Done. Copy the ticket link. The DXDiag helper uploads onto this same result.");
    } catch (error) {
      setStatus("Test finished, but the ticket link could not be saved. Screenshot these numbers.", true);
    }
  } catch (error) {
    setStatus("The speedtest could not finish. Stay on this tab and try again.", true);
  } finally {
    running = false;
    goBtn.disabled = false;
    goBtn.classList.remove("is-running");
    goLabel.textContent = "Test again";
    clearInterval(progressTimer);
  }
}

goBtn?.addEventListener("click", runTest);

document.querySelectorAll("[data-copy]").forEach((button) => {
  button.addEventListener("click", async () => {
    const value = button.getAttribute("data-copy") || "";
    if (!value) return;
    try {
      await copyText(value);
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

copyBtn?.addEventListener("click", async () => {
  const value = linkEl.value.trim();
  if (!value) return;
  try {
    await copyText(value);
    copyBtn.textContent = "Copied";
    setTimeout(() => {
      copyBtn.textContent = "Copy link";
    }, 1400);
  } catch (error) {
    copyBtn.textContent = "Copy failed";
  }
});

function gpuInfo() {
  try {
    const canvas = document.createElement("canvas");
    const gl = canvas.getContext("webgl") || canvas.getContext("experimental-webgl");
    if (!gl) return "Not available";
    const info = gl.getExtension("WEBGL_debug_renderer_info");
    if (!info) {
      return gl.getParameter(gl.RENDERER) || "Not available";
    }
    return gl.getParameter(info.UNMASKED_RENDERER_WEBGL) || "Not available";
  } catch (error) {
    return "Not available";
  }
}

async function uaDetails() {
  const data = navigator.userAgentData;
  if (!data?.getHighEntropyValues) {
    return {
      platform: navigator.platform || "Unknown",
      platformVersion: "",
      architecture: "",
      bitness: "",
      brands: "",
      mobile: data?.mobile ? "yes" : "no",
    };
  }
  try {
    const high = await data.getHighEntropyValues([
      "architecture",
      "bitness",
      "model",
      "platformVersion",
      "fullVersionList",
      "wow64",
    ]);
    const brands = (high.fullVersionList || data.brands || [])
      .filter((item) => item.brand && !String(item.brand).startsWith("Not"))
      .map((item) => `${item.brand} ${item.version}`)
      .join(", ");
    return {
      platform: high.platform || data.platform || navigator.platform || "Unknown",
      platformVersion: high.platformVersion || "",
      architecture: high.architecture || "",
      bitness: high.bitness || "",
      model: high.model || "",
      brands,
      mobile: data.mobile ? "yes" : "no",
      wow64: high.wow64 ? "yes" : "no",
    };
  } catch (error) {
    return {
      platform: data.platform || navigator.platform || "Unknown",
      platformVersion: "",
      architecture: "",
      bitness: "",
      brands: "",
      mobile: data.mobile ? "yes" : "no",
    };
  }
}

function connectionInfo() {
  const net = navigator.connection || navigator.mozConnection || navigator.webkitConnection;
  if (!net) return "Not available";
  const parts = [];
  if (net.effectiveType) parts.push(net.effectiveType);
  if (Number.isFinite(net.downlink)) parts.push(`~${net.downlink} Mbps estimate`);
  if (Number.isFinite(net.rtt)) parts.push(`${net.rtt} ms RTT estimate`);
  if (net.saveData) parts.push("data saver on");
  return parts.join(", ") || "Not available";
}

function formatDeviceReport(ua) {
  const ram = navigator.deviceMemory ? `${navigator.deviceMemory} GB approximate` : "Not available";
  const cores = navigator.hardwareConcurrency || "Not available";
  const screenText = `${screen.width}x${screen.height} (available ${screen.availWidth}x${screen.availHeight}), ${screen.colorDepth}-bit, ${window.devicePixelRatio || 1}x scale`;
  const os = [ua.platform, ua.platformVersion && `version ${ua.platformVersion}`, ua.architecture, ua.bitness && `${ua.bitness}-bit`, ua.model]
    .filter(Boolean)
    .join(", ");
  const now = new Date().toLocaleString("en-US", { timeZone: "America/New_York" });
  return [
    "TARP QA PC info",
    `Collected: ${now} ET`,
    `OS: ${os || "Unknown"}`,
    `Browser: ${ua.brands || "See user agent"}`,
    `Mobile: ${ua.mobile || "unknown"}`,
    `CPU cores: ${cores}`,
    `RAM: ${ram}`,
    `Screen: ${screenText}`,
    `Viewport: ${window.innerWidth}x${window.innerHeight}`,
    `GPU: ${gpuInfo()}`,
    `Network: ${connectionInfo()}`,
    `Language: ${navigator.language || "Unknown"}`,
    `Timezone: ${Intl.DateTimeFormat().resolvedOptions().timeZone || "Unknown"}`,
    `Touch points: ${navigator.maxTouchPoints || 0}`,
    `User agent: ${navigator.userAgent}`,
    "",
    "This is only what the browser can share. It is not a full DXDiag.",
  ].join("\n");
}

async function collectDeviceInfo() {
  const ua = await uaDetails();
  collectedDeviceInfo = formatDeviceReport(ua);
  if (deviceText) deviceText.value = collectedDeviceInfo;
  if (deviceCopyBtn) deviceCopyBtn.disabled = false;
  return collectedDeviceInfo;
}

deviceCopyBtn?.addEventListener("click", async () => {
  const value = deviceText?.value.trim() || "";
  if (!value) return;
  try {
    await copyText(value);
    deviceCopyBtn.textContent = "Copied";
    setTimeout(() => {
      deviceCopyBtn.textContent = "Copy PC info";
    }, 1400);
  } catch (error) {
    deviceCopyBtn.textContent = "Copy failed";
  }
});

async function attachToResult() {
  if (attaching) return;
  if (!currentResultId) {
    setStatus("Run the speedtest first, then save PC info and DXDiag onto that result.", true);
    return;
  }

  attaching = true;
  if (attachBtn) {
    attachBtn.disabled = true;
    attachBtn.textContent = "Saving…";
  }

  try {
    let deviceInfo = "";
    try {
      deviceInfo = await collectDeviceInfo();
    } catch (error) {
      deviceInfo = collectedDeviceInfo || deviceText?.value.trim() || "";
    }

    const file = dxdiagFile?.files?.[0] || null;
    if (!deviceInfo && !file) {
      throw new Error("PC info could not be collected. Choose a DXDiag .txt file and try again.");
    }

    const body = new FormData();
    body.append("id", currentResultId);
    if (deviceInfo) body.append("deviceInfo", deviceInfo);
    if (file) body.append("dxdiag", file);

    const response = await fetch(ATTACH_URL, {
      method: "POST",
      body,
      cache: "no-store",
    });
    const payload = await response.json().catch(() => ({}));
    const id = String(payload.id || "").toLowerCase();
    if (!response.ok || !/^[a-f0-9]{12}$/.test(id)) {
      throw new Error(payload.error || "The extra details could not be saved onto this result.");
    }

    window.location.href = payload.url || `/qa/?id=${id}`;
  } catch (error) {
    setStatus(error.message || "The extra details could not be saved onto this result.", true);
    if (attachBtn) {
      attachBtn.disabled = false;
      attachBtn.textContent = "Save PC info to this result";
    }
    attaching = false;
  }
}

attachBtn?.addEventListener("click", attachToResult);

if (deviceText?.value.trim()) {
  collectedDeviceInfo = deviceText.value.trim();
  if (deviceCopyBtn) deviceCopyBtn.disabled = false;
}

if (attachBtn) attachBtn.disabled = !currentResultId;
