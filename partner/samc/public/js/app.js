const portalLive = {
  busy: false,
  clockTimer: 0,
  carouselTimer: 0,
  watchTimer: 0,
};

function portalCanLive() {
  return Boolean(document.body.classList.contains("portal-app") && document.getElementById("main"));
}

function portalSameOrigin(url) {
  try {
    return new URL(url, window.location.href).origin === window.location.origin;
  } catch (error) {
    return false;
  }
}

function portalIsFullNav(url) {
  const path = new URL(url, window.location.href).pathname.toLowerCase();
  return /\/(logout|oauth|index)\.php$/.test(path) || path.endsWith("/logout.php") || path.endsWith("/oauth.php");
}

function portalToast(message, isError = false) {
  if (!message) return;
  let toast = document.querySelector("[data-portal-toast]");
  if (!toast) {
    toast = document.createElement("p");
    toast.dataset.portalToast = "true";
    toast.className = "portal-toast";
    document.body.append(toast);
  }
  toast.textContent = message;
  toast.classList.toggle("is-error", isError);
  toast.hidden = false;
  window.clearTimeout(portalToast.timer);
  portalToast.timer = window.setTimeout(() => {
    toast.hidden = true;
  }, 3200);
}

function portalStatusFrom(doc) {
  const error = doc.querySelector("#main .form-status.error");
  if (error && error.textContent.trim()) {
    return { text: error.textContent.trim(), error: true };
  }
  const flash = [...doc.querySelectorAll("#main .form-status")].find((node) => !node.classList.contains("error") && node.textContent.trim());
  return flash ? { text: flash.textContent.trim(), error: false } : null;
}

function portalSwap(doc) {
  const nextHeader = doc.querySelector("header.site-header");
  const nextNav = doc.querySelector("#site-nav");
  const nextBar = doc.querySelector(".user-bar");
  const nextMain = doc.querySelector("#main");
  const nextFooter = doc.querySelector(".site-footer");
  if (!nextMain) return false;

  document.title = doc.title;
  if (nextHeader && document.querySelector("header.site-header")) {
    document.querySelector("header.site-header").replaceWith(nextHeader);
  }
  if (nextNav && document.querySelector("#site-nav")) {
    document.querySelector("#site-nav").replaceWith(nextNav);
  }
  if (nextBar && document.querySelector(".user-bar")) {
    document.querySelector(".user-bar").replaceWith(nextBar);
  }
  document.getElementById("main").replaceWith(nextMain);
  if (nextFooter && document.querySelector(".site-footer")) {
    document.querySelector(".site-footer").replaceWith(nextFooter);
  }
  return true;
}

function portalWatchPage() {
  const path = window.location.pathname.toLowerCase();
  return path.endsWith("/dashboard.php") || path.endsWith("/roster.php");
}

function portalUserEditing() {
  const active = document.activeElement;
  return active instanceof HTMLElement && Boolean(active.closest("input, textarea, select, [contenteditable='true']"));
}

function portalCarouselIndex() {
  const active = document.querySelector("[data-carousel-dot].is-active");
  return active ? Number(active.getAttribute("data-carousel-dot") || 0) : 0;
}

function portalMenuOpen() {
  return document.querySelector(".menu-toggle")?.getAttribute("aria-expanded") === "true";
}

function portalRestoreMenu() {
  const toggle = document.querySelector(".menu-toggle");
  const sideNav = document.querySelector(".side-nav");
  if (!toggle || !sideNav) return;
  sideNav.classList.add("open");
  toggle.setAttribute("aria-expanded", "true");
}

async function portalLoad(url, options = {}) {
  if (!portalCanLive() || portalLive.busy) return false;
  portalLive.busy = true;
  const quiet = Boolean(options.quiet);
  if (!quiet) document.body.classList.add("portal-busy");
  const keepScroll = Boolean(options.keepScroll);
  const scrollY = window.scrollY;
  const carouselIndex = quiet ? portalCarouselIndex() : 0;
  const menuOpen = quiet && portalMenuOpen();
  try {
    const response = await fetch(url, {
      method: options.method || "GET",
      body: options.body,
      credentials: "same-origin",
      headers: { "X-Portal-Live": "1" },
      redirect: "follow",
    });
    const finalUrl = response.url || url;
    const type = response.headers.get("content-type") || "";
    if (!type.includes("text/html")) {
      const text = (await response.text()).trim();
      if (!quiet) portalToast(text || "That action could not be completed.", true);
      return false;
    }
    const html = await response.text();
    const doc = new DOMParser().parseFromString(html, "text/html");
    if (!doc.getElementById("main") || !doc.body.classList.contains("portal-app")) {
      if (!quiet) window.location.href = finalUrl;
      return false;
    }
    const postStatus = (options.method || "GET").toUpperCase() === "POST" ? portalStatusFrom(doc) : null;
    if (!portalSwap(doc)) {
      if (!quiet) window.location.href = finalUrl;
      return false;
    }
    const next = new URL(finalUrl, window.location.href);
    if (options.history !== "none") {
      const method = options.history === "replace" ? "replaceState" : "pushState";
      window.history[method]({}, "", next.pathname + next.search + next.hash);
    }
    initPortalPage({ carouselIndex, menuOpen });
    if (postStatus) portalToast(postStatus.text, postStatus.error);
    if (keepScroll) {
      window.scrollTo(0, scrollY);
    } else if (next.hash) {
      document.getElementById(next.hash.slice(1))?.scrollIntoView();
    } else {
      window.scrollTo(0, 0);
    }
    return true;
  } catch (error) {
    if (quiet) return false;
    if (options.fallback) options.fallback();
    else portalToast("The page could not update. Try again.", true);
    return false;
  } finally {
    portalLive.busy = false;
    document.body.classList.remove("portal-busy");
  }
}

function portalRefreshWatch() {
  if (!portalWatchPage() || portalLive.busy || document.hidden || portalUserEditing()) return;
  portalLoad(window.location.href, {
    quiet: true,
    keepScroll: true,
    history: "none",
  });
}

function bindPortalWatch() {
  if (!portalCanLive() || portalLive.watchTimer) return;
  portalLive.watchTimer = window.setInterval(portalRefreshWatch, 8000);
  document.addEventListener("visibilitychange", () => {
    if (!document.hidden) portalRefreshWatch();
  });
}

function portalGo(url, keepScroll = false) {
  return portalLoad(url, { keepScroll, history: "push" });
}

function initUniformToggles() {
  document.querySelectorAll(".uniform-admin-wrap .uniform-gender-toggle").forEach((toggle) => {
    const wrap = toggle.closest(".uniform-admin-wrap");
    const select = wrap ? wrap.querySelector('select[name="gender"]') : null;
    if (!select) return;
    const syncGender = () => {
      select.value = toggle.checked ? "female" : "male";
    };
    toggle.addEventListener("change", syncGender);
    syncGender();
  });
}

function initLiveClock() {
  const clockFormat = new Intl.DateTimeFormat("en-US", {
    timeZone: "America/New_York",
    month: "short",
    day: "numeric",
    year: "numeric",
    hour: "numeric",
    minute: "2-digit",
    second: "2-digit",
    hour12: true,
    timeZoneName: "short",
  });
  const renderClock = () => {
    const liveClock = document.querySelector("[data-live-clock]");
    if (!liveClock) return;
    const parts = clockFormat.formatToParts(new Date());
    const value = (type) => parts.find((part) => part.type === type)?.value || "";
    liveClock.textContent = `${value("month")} ${value("day")}, ${value("year")} ${value("hour")}:${value("minute")}:${value("second")} ${value("dayPeriod")} ${value("timeZoneName")}`;
    liveClock.setAttribute("datetime", new Date().toISOString());
  };
  renderClock();
  if (!portalLive.clockTimer) {
    portalLive.clockTimer = window.setInterval(renderClock, 1000);
  }
}

function initCopyReport() {
  const copyReport = document.querySelector("[data-copy-report]");
  const correctedReport = document.querySelector("[data-corrected-report]");
  if (!copyReport || !correctedReport) return;
  copyReport.addEventListener("click", async () => {
    const text = correctedReport.textContent || "";
    try {
      await navigator.clipboard.writeText(text);
      copyReport.textContent = "Copied";
    } catch (error) {
      copyReport.textContent = "Copy failed";
    }
  });
}

function initMenu() {
  const toggle = document.querySelector(".menu-toggle");
  const sideNav = document.querySelector(".side-nav");
  if (!toggle || !sideNav) return;
  toggle.addEventListener("click", () => {
    const open = sideNav.classList.toggle("open");
    toggle.setAttribute("aria-expanded", String(open));
  });
  sideNav.querySelectorAll("a").forEach((link) => {
    link.addEventListener("click", () => {
      sideNav.classList.remove("open");
      toggle.setAttribute("aria-expanded", "false");
    });
  });
}

function initEditToggles() {
  document.querySelectorAll(".edit-toggle").forEach((button) => {
    button.addEventListener("click", () => {
      const row = document.getElementById(button.dataset.editRow || "");
      if (!row) return;
      const open = row.hasAttribute("hidden");
      document.querySelectorAll(".edit-row").forEach((item) => item.setAttribute("hidden", ""));
      document.querySelectorAll(".edit-toggle").forEach((item) => {
        item.textContent = "Edit";
      });
      if (open) {
        row.removeAttribute("hidden");
        button.textContent = "Close";
      }
    });
  });
}

function initSopEditor() {
  const sopEditor = document.querySelector("[data-sop-editor]");
  if (!sopEditor) return;
  const chapterField = sopEditor.querySelector('[data-sop-field="chapter"]');
  const titleField = sopEditor.querySelector('[data-sop-field="title"]');
  const blocksField = sopEditor.querySelector('[data-sop-field="blocks"]');
  const imageInput = sopEditor.querySelector("[data-sop-image-input]");
  const csrfField = sopEditor.querySelector('[name="csrf"]');

  const cleanText = (value) => value.replace(/\u00a0/g, " ").replace(/\s+/g, " ").trim();

  const isBoldNode = (node) => {
    if (!(node instanceof HTMLElement)) return false;
    if (node.tagName === "B" || node.tagName === "STRONG") return true;
    const weight = node.style && node.style.fontWeight;
    return weight === "bold" || weight === "700";
  };

  const isUnderlineNode = (node) => {
    if (!(node instanceof HTMLElement)) return false;
    if (node.tagName === "U") return true;
    const decoration = ((node.style && (node.style.textDecorationLine || node.style.textDecoration)) || "").toLowerCase();
    return decoration.includes("underline");
  };

  const serializeRich = (root) => {
    const walk = (node) => {
      if (node.nodeType === Node.TEXT_NODE) {
        return node.nodeValue || "";
      }
      if (!(node instanceof HTMLElement)) return "";
      let inner = [...node.childNodes].map(walk).join("");
      if (isUnderlineNode(node)) {
        const text = cleanText(inner);
        inner = text ? `__${text}__` : "";
      }
      if (isBoldNode(node)) {
        const text = cleanText(inner);
        inner = text ? `**${text}**` : "";
      }
      return inner;
    };
    return cleanText(walk(root));
  };

  const serializeBlocks = () => {
    const blocks = [];
    [...blocksField.children].forEach((node) => {
      if (!(node instanceof HTMLElement)) return;
      if (node.matches("p")) {
        const text = serializeRich(node);
        if (text) blocks.push({ type: "p", text });
        return;
      }
      if (node.matches("h3, h4")) {
        const text = serializeRich(node);
        if (text) blocks.push({ type: node.tagName.toLowerCase(), text });
        return;
      }
      if (node.matches("ul")) {
        const items = [...node.querySelectorAll("li")]
          .map((item) => ({
            text: serializeRich(item.querySelector("span") || item),
            level: item.classList.contains("sop-subitem") ? 1 : 0,
          }))
          .filter((item) => item.text);
        if (items.length) blocks.push({ type: "ul", items });
        return;
      }
      if (node.matches("[data-sop-block='table']")) {
        const table = node.querySelector("table");
        if (!table) return;
        const headers = [...table.querySelectorAll("thead th")].map((cell) => serializeRich(cell));
        const rows = [...table.querySelectorAll("tbody tr")].map((row) =>
          [...row.querySelectorAll("td")].map((cell) => serializeRich(cell))
        ).filter((row) => row.some(Boolean));
        if (headers.some(Boolean) || rows.length) {
          blocks.push({ type: "table", headers, rows });
        }
        return;
      }
      if (node.matches("[data-sop-block='image']")) {
        const file = node.dataset.file || "";
        if (!file) return;
        const captionNode = node.querySelector("figcaption");
        const caption = captionNode ? serializeRich(captionNode) : "";
        blocks.push({
          type: "image",
          file,
          alt: node.dataset.alt || caption,
          caption,
        });
      }
    });
    return blocks;
  };

  const serialize = () => {
    sopEditor.querySelector('[name="chapter"]').value = cleanText(chapterField.textContent || "");
    sopEditor.querySelector('[name="title"]').value = cleanText(titleField.textContent || "");
    sopEditor.querySelector('[name="blocks"]').value = JSON.stringify(serializeBlocks());
  };

  const placeCaretAtEnd = (element) => {
    element.focus();
    const range = document.createRange();
    range.selectNodeContents(element);
    range.collapse(false);
    const selection = window.getSelection();
    selection.removeAllRanges();
    selection.addRange(range);
  };

  const insertAfterActive = (element) => {
    const active = document.activeElement;
    const block = active instanceof HTMLElement ? active.closest("[data-sop-field='blocks'] > *") : null;
    if (block && block.parentElement === blocksField) {
      block.after(element);
    } else {
      blocksField.append(element);
    }
  };

  const addParagraph = (after = null) => {
    const paragraph = document.createElement("p");
    paragraph.contentEditable = "true";
    paragraph.dataset.sopBlock = "p";
    paragraph.dataset.placeholder = "Write a paragraph";
    if (after && after.parentElement === blocksField) {
      after.after(paragraph);
    } else {
      insertAfterActive(paragraph);
    }
    placeCaretAtEnd(paragraph);
    serialize();
  };

  const addHeading = () => {
    const heading = document.createElement("h3");
    heading.className = "sop-subhead";
    heading.contentEditable = "true";
    heading.dataset.sopBlock = "h3";
    heading.dataset.placeholder = "Heading";
    insertAfterActive(heading);
    placeCaretAtEnd(heading);
    serialize();
  };

  const addBullet = (after = null) => {
    const item = document.createElement("li");
    const text = document.createElement("span");
    text.contentEditable = "true";
    text.dataset.placeholder = "Bullet point";
    item.append(text);
    const afterItem = after ? after.closest("li") : null;
    const currentList = afterItem ? afterItem.parentElement : null;
    if (afterItem && currentList && currentList.parentElement === blocksField) {
      afterItem.after(item);
    } else {
      const active = document.activeElement;
      const activeList = active instanceof HTMLElement ? active.closest("ul") : null;
      let list = activeList && activeList.parentElement === blocksField ? activeList : null;
      if (!list) {
        list = document.createElement("ul");
        list.className = "list sop-editor-list";
        list.dataset.sopBlock = "ul";
        insertAfterActive(list);
      }
      list.append(item);
    }
    placeCaretAtEnd(text);
    serialize();
  };

  const addImageFigure = (image) => {
    const figure = document.createElement("figure");
    figure.className = "sop-figure";
    figure.dataset.sopBlock = "image";
    figure.dataset.file = image.file;
    figure.dataset.alt = image.alt || image.file;
    const img = document.createElement("img");
    img.src = image.url;
    img.alt = image.alt || "SOP image";
    const caption = document.createElement("figcaption");
    caption.contentEditable = "true";
    caption.dataset.placeholder = "Image caption";
    caption.textContent = image.alt || "";
    const remove = document.createElement("button");
    remove.className = "btn btn-secondary sop-image-remove";
    remove.type = "button";
    remove.dataset.sopRemoveImage = "true";
    remove.textContent = "Remove image";
    figure.append(img, caption, remove);
    insertAfterActive(figure);
    serialize();
  };

  const applyFormat = (command) => {
    const selection = window.getSelection();
    if (!selection || selection.rangeCount === 0 || selection.isCollapsed) return;
    const anchor = selection.anchorNode;
    const element = anchor instanceof HTMLElement ? anchor : anchor && anchor.parentElement;
    if (!(element instanceof HTMLElement) || !element.closest("[data-sop-field='blocks']")) return;
    document.execCommand(command);
    serialize();
  };

  const bindFormatButton = (selector, command) => {
    const button = sopEditor.querySelector(selector);
    if (!button) return;
    button.addEventListener("mousedown", (event) => {
      event.preventDefault();
    });
    button.addEventListener("click", () => applyFormat(command));
  };

  bindFormatButton("[data-sop-bold]", "bold");
  bindFormatButton("[data-sop-underline]", "underline");

  sopEditor.querySelectorAll("[data-sop-add]").forEach((button) => {
    button.addEventListener("click", () => {
      if (button.dataset.sopAdd === "bullet") {
        addBullet();
      } else if (button.dataset.sopAdd === "heading") {
        addHeading();
      } else if (button.dataset.sopAdd === "image") {
        imageInput.click();
      } else {
        addParagraph();
      }
    });
  });

  imageInput.addEventListener("change", async () => {
    const file = imageInput.files && imageInput.files[0];
    imageInput.value = "";
    if (!file) return;
    const payload = new FormData();
    payload.append("csrf", csrfField.value);
    payload.append("action", "upload_sop_image");
    payload.append("image", file);
    try {
      const response = await fetch(sopEditor.dataset.sopUploadUrl || "admin.php?section=sops", {
        method: "POST",
        body: payload,
        credentials: "same-origin",
      });
      const result = await response.json();
      if (!result.ok) {
        window.alert(result.error || "The image could not be uploaded.");
        return;
      }
      addImageFigure(result);
    } catch (error) {
      window.alert("The image could not be uploaded.");
    }
  });

  sopEditor.addEventListener("click", (event) => {
    const target = event.target;
    if (!(target instanceof HTMLElement) || !target.matches("[data-sop-remove-image]")) return;
    const figure = target.closest("[data-sop-block='image']");
    if (figure) {
      figure.remove();
      serialize();
    }
  });

  sopEditor.addEventListener("keydown", (event) => {
    const target = event.target;
    if (!(target instanceof HTMLElement)) return;

    if ((event.ctrlKey || event.metaKey) && event.key.toLowerCase() === "b") {
      event.preventDefault();
      applyFormat("bold");
      return;
    }

    if ((event.ctrlKey || event.metaKey) && event.key.toLowerCase() === "u") {
      event.preventDefault();
      applyFormat("underline");
      return;
    }

    if ((target === chapterField || target === titleField) && event.key === "Enter") {
      event.preventDefault();
      const firstParagraph = blocksField.querySelector("p");
      if (firstParagraph) {
        placeCaretAtEnd(firstParagraph);
      } else {
        addParagraph();
      }
      return;
    }

    if (target.matches("[data-sop-field='blocks'] > p, [data-sop-field='blocks'] > h3, [data-sop-field='blocks'] > h4") && event.key === "Enter") {
      event.preventDefault();
      addParagraph(target);
      return;
    }

    if (target.matches(".sop-editor-list li span") && event.key === "Enter") {
      event.preventDefault();
      addBullet(target);
      return;
    }

    if (target.matches("[data-sop-field='blocks'] > p") && event.key === "Backspace" && cleanText(target.textContent || "") === "") {
      const blocks = [...blocksField.children];
      if (blocks.length > 1) {
        event.preventDefault();
        const previous = target.previousElementSibling;
        target.remove();
        if (previous instanceof HTMLElement) {
          const editable = previous.matches("[contenteditable='true']")
            ? previous
            : previous.querySelector("[contenteditable='true']");
          if (editable) placeCaretAtEnd(editable);
        }
        serialize();
      }
      return;
    }

    if (target.matches(".sop-editor-list li span") && event.key === "Backspace" && cleanText(target.textContent || "") === "") {
      event.preventDefault();
      const item = target.closest("li");
      const list = item ? item.parentElement : null;
      const previous = item ? item.previousElementSibling : null;
      if (item && list && list.querySelectorAll("li").length > 1) {
        item.remove();
        const previousText = previous ? previous.querySelector("span") : null;
        if (previousText) {
          placeCaretAtEnd(previousText);
        }
      } else if (item && list && blocksField.children.length > 1) {
        list.remove();
      }
      serialize();
    }
  });

  sopEditor.addEventListener("paste", (event) => {
    const target = event.target;
    if (!(target instanceof HTMLElement) || !target.isContentEditable) return;
    event.preventDefault();
    const text = event.clipboardData ? event.clipboardData.getData("text/plain") : "";
    document.execCommand("insertText", false, text);
  });

  sopEditor.addEventListener("input", serialize);
  sopEditor.addEventListener("submit", (event) => {
    serialize();
    const blocks = serializeBlocks();
    if (!sopEditor.querySelector('[name="chapter"]').value || !sopEditor.querySelector('[name="title"]').value || !blocks.length) {
      event.preventDefault();
      window.alert("Enter a chapter, title, and at least one paragraph, list, table, or image.");
    }
  });
}

function initTocFilter() {
  const tocFilter = document.querySelector("[data-sop-toc-filter]");
  if (!tocFilter) return;
  const items = [...document.querySelectorAll(".book-toc li")];
  const empty = document.querySelector("[data-sop-toc-empty]");
  const applyFilter = () => {
    const query = tocFilter.value.trim().toLowerCase();
    let visible = 0;
    items.forEach((item) => {
      const link = item.querySelector("a");
      const haystack = ((link && link.dataset.search) || item.textContent || "").toLowerCase();
      const show = query === "" || haystack.includes(query);
      item.hidden = !show;
      if (show) visible += 1;
    });
    if (empty) empty.hidden = visible !== 0;
  };
  tocFilter.addEventListener("input", applyFilter);
}

function initCarousel(startIndex = 0) {
  window.clearInterval(portalLive.carouselTimer);
  portalLive.carouselTimer = 0;
  const carousel = document.querySelector("[data-carousel]");
  if (!carousel) return;
  const slides = [...carousel.querySelectorAll("[data-carousel-slide]")];
  const dots = [...carousel.querySelectorAll("[data-carousel-dot]")];
  const prev = carousel.querySelector("[data-carousel-prev]");
  const next = carousel.querySelector("[data-carousel-next]");
  if (slides.length <= 1) return;
  let index = 0;
  const show = (nextIndex) => {
    index = (nextIndex + slides.length) % slides.length;
    slides.forEach((slide, slideIndex) => {
      const active = slideIndex === index;
      slide.classList.toggle("is-active", active);
      slide.toggleAttribute("hidden", !active);
    });
    dots.forEach((dot, dotIndex) => {
      dot.classList.toggle("is-active", dotIndex === index);
    });
  };
  const start = () => {
    window.clearInterval(portalLive.carouselTimer);
    portalLive.carouselTimer = window.setInterval(() => show(index + 1), 5000);
  };
  prev?.addEventListener("click", () => {
    show(index - 1);
    start();
  });
  next?.addEventListener("click", () => {
    show(index + 1);
    start();
  });
  dots.forEach((dot) => {
    dot.addEventListener("click", () => {
      show(Number(dot.getAttribute("data-carousel-dot") || 0));
      start();
    });
  });
  carousel.addEventListener("mouseenter", () => window.clearInterval(portalLive.carouselTimer));
  carousel.addEventListener("mouseleave", start);
  show(startIndex);
  start();
}

function initAutosubmit() {
  document.querySelectorAll("[data-autosubmit]").forEach((control) => {
    if (!(control instanceof HTMLElement) || control.dataset.autosubmitBound === "1") return;
    control.dataset.autosubmitBound = "1";
    control.addEventListener("change", () => {
      const form = control instanceof HTMLSelectElement || control instanceof HTMLInputElement || control instanceof HTMLTextAreaElement
        ? control.form
        : control.closest("form");
      if (!form) return;
      if (typeof form.requestSubmit === "function") form.requestSubmit();
      else form.submit();
    });
  });
}

function initPortalPage(state = {}) {
  initAutosubmit();
  initUniformToggles();
  initLiveClock();
  initCopyReport();
  initMenu();
  if (state.menuOpen) portalRestoreMenu();
  initEditToggles();
  initSopEditor();
  initTocFilter();
  initCarousel(Number(state.carouselIndex || 0));
}

function bindPortalLive() {
  if (!portalCanLive() || document.body.dataset.portalLiveBound === "1") return;
  document.body.dataset.portalLiveBound = "1";

  document.addEventListener("submit", (event) => {
    const form = event.target;
    if (!(form instanceof HTMLFormElement) || event.defaultPrevented) return;
    const confirmMessage = form.getAttribute("data-confirm");
    if (confirmMessage && !window.confirm(confirmMessage)) {
      event.preventDefault();
      return;
    }
    if (form.dataset.fullNav === "true" || form.target === "_blank") return;
    const action = form.getAttribute("action") || window.location.href;
    if (!portalSameOrigin(action) || portalIsFullNav(action)) return;
    event.preventDefault();
    const method = (form.getAttribute("method") || "get").toLowerCase();
    const keepScroll = method === "post";
    if (method === "get") {
      const url = new URL(action, window.location.href);
      url.search = new URLSearchParams(new FormData(form)).toString();
      portalLoad(url.toString(), {
        keepScroll: false,
        fallback: () => form.submit(),
      });
      return;
    }
    portalLoad(action, {
      method: "POST",
      body: new FormData(form),
      keepScroll,
      fallback: () => form.submit(),
    });
  });

  document.addEventListener("click", (event) => {
    const link = event.target instanceof Element ? event.target.closest("a[href]") : null;
    if (!link || event.defaultPrevented || event.button !== 0 || event.metaKey || event.ctrlKey || event.shiftKey || event.altKey) {
      return;
    }
    if (link.target === "_blank" || link.hasAttribute("download") || link.dataset.fullNav === "true") return;
    const href = link.getAttribute("href") || "";
    if (href.startsWith("#") || href.startsWith("mailto:") || href.startsWith("tel:")) return;
    if (!portalSameOrigin(link.href) || portalIsFullNav(link.href)) return;
    const next = new URL(link.href);
    if (next.pathname === window.location.pathname && next.search === window.location.search && next.hash) return;
    if (!next.pathname.includes("/partner/")) return;
    event.preventDefault();
    portalGo(link.href);
  });

  window.addEventListener("popstate", () => {
    portalLoad(window.location.href, { history: "none", keepScroll: false });
  });

  document.addEventListener("keydown", (event) => {
    const book = document.querySelector(".book[data-page]");
    if (!book) return;
    const target = event.target;
    if (target instanceof HTMLElement && target.closest("input, textarea, select, [contenteditable='true']")) {
      return;
    }
    const prev = document.querySelector('.book-controls a[href*="p="]');
    const next = document.querySelectorAll(".book-controls a")[1];
    if (event.key === "ArrowRight" && next && next.getAttribute("aria-disabled") !== "true") {
      book.classList.add("flip-next");
      portalGo(next.href);
    }
    if (event.key === "ArrowLeft" && prev && prev.getAttribute("aria-disabled") !== "true") {
      book.classList.add("flip-prev");
      portalGo(prev.href);
    }
  });
}

initPortalPage();
bindPortalLive();
bindPortalWatch();
