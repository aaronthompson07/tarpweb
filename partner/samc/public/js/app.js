document.querySelectorAll(".uniform-admin-wrap .uniform-gender-toggle").forEach((toggle) => {
  const wrap = toggle.closest(".uniform-admin-wrap");
  const select = wrap ? wrap.querySelector('select[name="gender"]') : null;
  if (!select) {
    return;
  }
  const syncGender = () => {
    select.value = toggle.checked ? "female" : "male";
  };
  toggle.addEventListener("change", syncGender);
  syncGender();
});

const liveClock = document.querySelector("[data-live-clock]");
if (liveClock) {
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
    const parts = clockFormat.formatToParts(new Date());
    const value = (type) => parts.find((part) => part.type === type)?.value || "";
    liveClock.textContent = `${value("month")} ${value("day")}, ${value("year")} ${value("hour")}:${value("minute")}:${value("second")} ${value("dayPeriod")} ${value("timeZoneName")}`;
    liveClock.setAttribute("datetime", new Date().toISOString());
  };
  renderClock();
  window.setInterval(renderClock, 1000);
}

const copyReport = document.querySelector("[data-copy-report]");
const correctedReport = document.querySelector("[data-corrected-report]");
if (copyReport && correctedReport) {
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

const toggle = document.querySelector(".menu-toggle");
const sideNav = document.querySelector(".side-nav");

if (toggle && sideNav) {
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

const sopEditor = document.querySelector("[data-sop-editor]");
if (sopEditor) {
  const chapterField = sopEditor.querySelector('[data-sop-field="chapter"]');
  const titleField = sopEditor.querySelector('[data-sop-field="title"]');
  const blocksField = sopEditor.querySelector('[data-sop-field="blocks"]');
  const imageInput = sopEditor.querySelector("[data-sop-image-input]");
  const csrfField = sopEditor.querySelector('[name="csrf"]');

  const cleanText = (value) => value.replace(/\u00a0/g, " ").replace(/\s+/g, " ").trim();

  const serializeBlocks = () => {
    const blocks = [];
    [...blocksField.children].forEach((node) => {
      if (!(node instanceof HTMLElement)) return;
      if (node.matches("p")) {
        const text = cleanText(node.textContent || "");
        if (text) blocks.push({ type: "p", text });
        return;
      }
      if (node.matches("h3, h4")) {
        const text = cleanText(node.textContent || "");
        if (text) blocks.push({ type: node.tagName.toLowerCase(), text });
        return;
      }
      if (node.matches("ul")) {
        const items = [...node.querySelectorAll("li")]
          .map((item) => ({
            text: cleanText((item.querySelector("span") || item).textContent || ""),
            level: item.classList.contains("sop-subitem") ? 1 : 0,
          }))
          .filter((item) => item.text);
        if (items.length) blocks.push({ type: "ul", items });
        return;
      }
      if (node.matches("[data-sop-block='table']")) {
        const table = node.querySelector("table");
        if (!table) return;
        const headers = [...table.querySelectorAll("thead th")].map((cell) => cleanText(cell.textContent || ""));
        const rows = [...table.querySelectorAll("tbody tr")].map((row) =>
          [...row.querySelectorAll("td")].map((cell) => cleanText(cell.textContent || ""))
        ).filter((row) => row.some(Boolean));
        if (headers.some(Boolean) || rows.length) {
          blocks.push({ type: "table", headers, rows });
        }
        return;
      }
      if (node.matches("[data-sop-block='image']")) {
        const file = node.dataset.file || "";
        if (!file) return;
        const caption = cleanText((node.querySelector("figcaption") || {}).textContent || "");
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
      const response = await fetch("admin.php?section=sops", {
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

const certBoards = document.querySelectorAll("[data-cert-board]");
if (certBoards.length) {
  certBoards.forEach((certBoard) => {
    certBoard.querySelectorAll("form").forEach((form) => {
      form.addEventListener("submit", () => {
        sessionStorage.setItem("samcCertScroll", String(window.scrollY));
      });
    });
  });
  const savedScroll = sessionStorage.getItem("samcCertScroll");
  if (savedScroll !== null) {
    sessionStorage.removeItem("samcCertScroll");
    const restore = () => window.scrollTo(0, Number(savedScroll) || 0);
    restore();
    window.requestAnimationFrame(restore);
  }
}

const tocFilter = document.querySelector("[data-sop-toc-filter]");
if (tocFilter) {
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

const book = document.querySelector(".book[data-page]");
if (book) {
  const page = Number(book.dataset.page || "1");
  const total = Number(book.dataset.total || "1");
  const prev = document.querySelector('.book-controls a[href*="p="]');
  const next = document.querySelectorAll(".book-controls a")[1];

  document.addEventListener("keydown", (event) => {
    const target = event.target;
    if (target instanceof HTMLElement && target.closest("input, textarea, select, [contenteditable='true']")) {
      return;
    }
    if (event.key === "ArrowRight" && next && next.getAttribute("aria-disabled") !== "true") {
      book.classList.add("flip-next");
      window.location.href = next.href;
    }
    if (event.key === "ArrowLeft" && prev && prev.getAttribute("aria-disabled") !== "true") {
      book.classList.add("flip-prev");
      window.location.href = prev.href;
    }
  });
}

const carousel = document.querySelector("[data-carousel]");
if (carousel) {
  const slides = [...carousel.querySelectorAll("[data-carousel-slide]")];
  const dots = [...carousel.querySelectorAll("[data-carousel-dot]")];
  const prev = carousel.querySelector("[data-carousel-prev]");
  const next = carousel.querySelector("[data-carousel-next]");
  if (slides.length > 1) {
    let index = 0;
    let timer = 0;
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
      window.clearInterval(timer);
      timer = window.setInterval(() => show(index + 1), 5000);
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
    carousel.addEventListener("mouseenter", () => window.clearInterval(timer));
    carousel.addEventListener("mouseleave", start);
    start();
  }
}
