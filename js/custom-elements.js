var _sharedStyleSheets = new Map();
var _supportsAdoptedStyleSheets =
  typeof CSSStyleSheet !== "undefined" &&
  typeof CSSStyleSheet.prototype.replaceSync === "function" &&
  typeof ShadowRoot !== "undefined" &&
  "adoptedStyleSheets" in ShadowRoot.prototype &&
  typeof fetch === "function";

function _getSharedStyleSheet(href) {
  let entry = _sharedStyleSheets.get(href);
  if (entry) return entry;
  const sheet = new CSSStyleSheet();
  entry = { sheet, loaded: false, listeners: [] };
  _sharedStyleSheets.set(href, entry);
  if (typeof window.fetchURL !== "function") {
    window.fetchURL = function (url) {
      try {
        const address = new URL(url, document.baseURI);
        address.username = "";
        address.password = "";
        return address.href;
      } catch (e) {
        return url;
      }
    };
  }
  const earlyCss = window.__earlyFetch && window.__earlyFetch["css:" + href];
  const textPromise = earlyCss
    ? (delete window.__earlyFetch["css:" + href], earlyCss)
    : fetch(fetchURL(href), { credentials: "same-origin" }).then((res) => (res.ok ? res.text() : ""));
  textPromise
    .then((css) => {
      try {
        sheet.replaceSync(css);
      } catch (e) {}
    })
    .catch(() => {})
    .finally(() => {
      entry.loaded = true;
      const listeners = entry.listeners;
      entry.listeners = [];
      for (let i = 0; i < listeners.length; i++) listeners[i]();
    });
  return entry;
}

var _sharedInlineSheets = new Map();

function _getSharedInlineSheet(key, cssText) {
  let sheet = _sharedInlineSheets.get(key);
  if (!sheet) {
    sheet = new CSSStyleSheet();
    try {
      sheet.replaceSync(cssText);
    } catch (e) {}
    _sharedInlineSheets.set(key, sheet);
  }
  return sheet;
}

class CustomHTMLElement extends HTMLElement {
  static stringAttributeNames = [];
  static booleanAttributeNames = [];
  static attributeChangeCallbacks = {};

  static get mutObservedAttributes() {
    return this.booleanAttributeNames.concat(this.stringAttributeNames);
  }

  pendingStyleLoad = false;

  customAttachShadow() {
    const shadow = this.attachShadow({ mode: "open" });
    const frag = this.constructor.template.content.cloneNode(true);
    if (_supportsAdoptedStyleSheets) {
      const sheets = [];
      let pending = 0;
      const inlineStyles = frag.querySelectorAll("style");
      for (let i = 0; i < inlineStyles.length; i++) {
        const st = inlineStyles[i];
        const key = (this.constructor.template.id || this.tagName) + ":" + i;
        sheets.push(_getSharedInlineSheet(key, st.textContent || ""));
        st.remove();
      }
      const styleLinks = frag.querySelectorAll('link[rel="stylesheet"]');
      for (let i = 0; i < styleLinks.length; i++) {
        const link = styleLinks[i];
        const href = link.getAttribute("href");
        if (!href) continue;
        link.remove();
        const entry = _getSharedStyleSheet(href);
        sheets.push(entry.sheet);
        if (!entry.loaded) {
          pending++;
          entry.listeners.push(() => {
            if (--pending === 0) {
              this.pendingStyleLoad = false;
              this.dispatchEvent(new CustomEvent("style-load"));
            }
          });
        }
      }
      if (sheets.length) shadow.adoptedStyleSheets = sheets;
      if (pending > 0) this.pendingStyleLoad = true;
      shadow.appendChild(frag);
    } else {
      shadow.appendChild(frag);
      const styleLinkEl = shadow.querySelector('link[rel="stylesheet"]');
      if (styleLinkEl && !styleLinkEl.sheet) {
        this.pendingStyleLoad = true;
        styleLinkEl.addEventListener(
          "load",
          () => {
            this.pendingStyleLoad = false;
            this.dispatchEvent(new CustomEvent("style-load"));
          },
          { once: true }
        );
      }
    }
    const partEls = [...shadow.querySelectorAll("[part]")];
    if (partEls.length) {
      this.parts = Object.fromEntries(
        partEls.map((e) => [e.getAttribute("part"), e])
      );
    }
    return shadow;
  }

  customDefineAttributes() {
    this._restartMutationObserver((pendingMutations) => {
      for (const attrName of this.constructor.stringAttributeNames) {
        if (!Object.prototype.hasOwnProperty.call(this, attrName)) {
          Object.defineProperty(this, attrName, {
            set(value) {
              if (value !== this.getAttribute(attrName)) {
                if (value !== null) {
                  this.setAttribute(attrName, value);
                } else {
                  this.removeAttribute(attrName);
                }
              }
            },
            get() {
              return this.getAttribute(attrName);
            },
          });
          pendingMutations.push({ attributeName: attrName, oldValue: null });
        }
      }
      for (const attrName of this.constructor.booleanAttributeNames) {
        if (!Object.prototype.hasOwnProperty.call(this, attrName)) {
          Object.defineProperty(this, attrName, {
            set(value) {
              const next = Boolean(value);
              if (next !== this.hasAttribute(attrName)) {
                this.toggleAttribute(attrName, next);
              }
            },
            get() {
              return this.hasAttribute(attrName);
            },
          });
          pendingMutations.push({ attributeName: attrName, oldValue: null });
        }
      }
    });
  }
  _restartMutationObserver(withoutObserver) {
    // Changing observedAttributes after calling customElements.define is not allowed.
    // Thus, instead of observedAttributes we use a MutationObserver
    // to support plugin-defined attributes.
    if (!this._mutationObserver) {
      this._mutationObserver = new MutationObserver(
        this._attributeMutationCallback.bind(this)
      );
    }
    // Process pending mutations now
    this._mutationObserver.disconnect();
    const pendingMutations = this._mutationObserver.takeRecords();
    withoutObserver(pendingMutations);
    this._attributeMutationCallback(pendingMutations);

    // Restart mutation observer
    this._mutationObserver.observe(this, {
      attributeFilter: this.constructor.mutObservedAttributes,
      attributeOldValue: true,
    });
  }

  _attributeMutationCallback(records) {
    for (const record of records) {
      const fn =
        this.constructor.attributeChangeCallbacks[record.attributeName];
      if (fn) {
        fn.call(this, record.oldValue, this.getAttribute(record.attributeName));
      }
    }
  }
}

//
// Plugin Helpers
//
function injectCustomElementAttribute(
  elementTag,
  attributeName,
  attributeChangedCallbackFn,
  isBooleanAttrib = false
) {
  const clazz = customElements.get(elementTag);
  if (!clazz) {
    throw new Error(`Custom element not defined: ${elementTag}!`);
  }
  (isBooleanAttrib
    ? clazz.booleanAttributeNames
    : clazz.stringAttributeNames
  ).push(attributeName);
  clazz.attributeChangeCallbacks[attributeName] = attributeChangedCallbackFn;
  for (const element of document.getElementsByTagName(elementTag)) {
    element.customDefineAttributes();
  }
}

function queryCustomElementShadowRoots(elementTag) {
  const template = customElements.get(elementTag).template;
  if (!template) {
    throw new Error(`Template not defined for custom element: ${elementTag}!`);
  }
  return [...document.getElementsByTagName(elementTag)]
    .map((element) => element.shadowRoot)
    .concat([template.content]);
}

function injectCustomElementCSS(elementTag, styleSheetURL) {
  if (_supportsAdoptedStyleSheets) {
    const template = customElements.get(elementTag).template;
    if (!template) {
      throw new Error(`Template not defined for custom element: ${elementTag}!`);
    }
    const injectStyleEl = Object.assign(document.createElement("link"), {
      rel: "stylesheet",
      href: styleSheetURL,
      type: "text/css",
    });
    const lastStyleEl = template.content.querySelector('link[rel="stylesheet"]:last-of-type');
    if (lastStyleEl) {
      lastStyleEl.after(injectStyleEl);
    } else {
      template.content.prepend(injectStyleEl);
    }
    const entry = _getSharedStyleSheet(styleSheetURL);
    for (const element of document.getElementsByTagName(elementTag)) {
      if (element.shadowRoot) {
        element.shadowRoot.adoptedStyleSheets = [
          ...element.shadowRoot.adoptedStyleSheets,
          entry.sheet,
        ];
      }
    }
    return;
  }
  for (const e of queryCustomElementShadowRoots(elementTag)) {
    const lastStyleEl = e.querySelector('link[rel="stylesheet"]:last-of-type');
    const injectStyleEl = Object.assign(document.createElement("link"), {
      rel: "stylesheet",
      href: styleSheetURL,
      type: "text/css",
    });
    if (lastStyleEl) {
      lastStyleEl.after(injectStyleEl);
    } else {
      e.prepend(injectStyleEl);
    }
  }
}
