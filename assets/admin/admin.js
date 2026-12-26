(function () {
  "use strict";

  var cfg = window.wpdocsAdmin || {};
  var root = (cfg.root || "/wp-json/wpdocs/v1").replace(/\/$/, "");
  var nonce = cfg.nonce || "";

  function headers() {
    return {
      Accept: "application/json",
      "X-WP-Nonce": nonce,
    };
  }

  function setBusy(el, on) {
    if (!el) return;
    el.classList.toggle("is-busy", !!on);
    if ("disabled" in el) {
      el.disabled = !!on;
    }
  }

  /* Kit .wenpai-preview line variant: state classes on the frame, text in
     .wenpai-preview__text. Products fill the slot; kit owns the look. */
  function previewText(out) {
    var t = out.querySelector(".wenpai-preview__text");
    if (!t) {
      t = document.createElement("p");
      t.className = "wenpai-preview__text";
      out.appendChild(t);
    }
    return t;
  }

  function showPreview(out, msg, kind) {
    if (!out) return;
    out.hidden = false;
    out.classList.remove("is-ok", "is-bad");
    if (kind === "ok") out.classList.add("is-ok");
    if (kind === "bad") out.classList.add("is-bad");
    previewText(out).textContent = msg;
  }

  function clearPreview(out) {
    if (!out) return;
    out.hidden = true;
    out.classList.remove("is-ok", "is-bad");
    var t = out.querySelector(".wenpai-preview__text");
    if (t) t.textContent = "";
  }

  function setFieldBad(input, on) {
    if (!input) return;
    input.classList.toggle("is-invalid", !!on);
    var field = input.closest(".field");
    if (!field) return;
    var bad = field.querySelector("[data-wpdocs-bad]");
    if (bad) bad.hidden = !on;
  }

  function setInputValue(id, value) {
    var el = document.getElementById(id);
    if (!el) return;
    el.value = value == null ? "" : String(value);
    setFieldBad(el, false);
  }

  function bindFill() {
    document.addEventListener("click", function (e) {
      var btn = e.target && e.target.closest
        ? e.target.closest("[data-wpdocs-fill]")
        : null;
      if (!btn) return;
      var raw = btn.getAttribute("data-wpdocs-fill") || "";
      var data;
      try {
        data = JSON.parse(raw);
      } catch (err) {
        return;
      }
      if (!data || typeof data !== "object") return;

      if (Object.prototype.hasOwnProperty.call(data, "wp_post_id")) {
        setInputValue("wp_post_id", data.wp_post_id);
        setInputValue("wp_post_type", data.wp_post_type || "post");
        setInputValue("docs_page_id", data.docs_page_id != null ? data.docs_page_id : 0);
        setInputValue("docs_book_slug", data.docs_book_slug || "");
        setInputValue("docs_page_slug", data.docs_page_slug || "");
        setInputValue("external_id", data.external_id || "");
        setInputValue("bind_source", data.source || "manual");
        setInputValue("bind_status", data.status || "active");
      }

      if (Object.prototype.hasOwnProperty.call(data, "wp_path")) {
        setInputValue("wp_path", data.wp_path || "");
        setInputValue(
          "docs_page_id",
          data.docs_page_id != null
            ? data.docs_page_id
            : data.page_id != null
              ? data.page_id
              : 0
        );
        setInputValue("redir_status", data.status || "matched");
        setInputValue("wp_title", data.wp_title || "");
      }

      var form =
        document.getElementById("wpdocs-bind-form") ||
        document.getElementById("wpdocs-redir-form") ||
        document.querySelector(".wenpai-app form[method='post']");
      if (form && form.scrollIntoView) {
        form.scrollIntoView({ behavior: "smooth", block: "start" });
      }
    });
  }

  function bindResolve() {
    var btn = document.querySelector("[data-wpdocs-resolve]");
    var input = document.getElementById("resolve-post");
    var out = document.querySelector("[data-resolve-out]");
    if (!btn || !input) return;

    function run() {
      var v = String(input.value || "").trim();
      if (!v || Number(v) < 1) {
        showPreview(out, "请填写有效的文章 ID 或文档页 ID。", "bad");
        setFieldBad(input, true);
        input.focus();
        return;
      }
      setFieldBad(input, false);
      setBusy(btn, true);
      clearPreview(out);
      showPreview(out, "反查中…", "");
      var q = "id=" + encodeURIComponent(v);
      fetch(root + "/bindings/resolve?" + q, {
        credentials: "same-origin",
        headers: headers(),
      })
        .then(function (r) {
          return r.json().then(function (data) {
            return { ok: r.ok, data: data };
          });
        })
        .then(function (res) {
          if (!res.ok || !res.data) {
            showPreview(out, "未找到绑定。", "bad");
            return;
          }
          var d = res.data && res.data.row;
          if (!d) {
            showPreview(out, "未找到绑定。", "bad");
            return;
          }
          var line =
            "文章 #" +
            (d.wp_post_id || "?") +
            " · " +
            (d.docs_book_slug || "") +
            "/" +
            (d.docs_page_slug || "") +
            " · 文档页 #" +
            (d.docs_page_id || 0);
          showPreview(out, line, "ok");
          if (d.wp_post_id) setInputValue("wp_post_id", d.wp_post_id);
          if (d.wp_post_type) setInputValue("wp_post_type", d.wp_post_type);
          if (d.docs_page_id != null) setInputValue("docs_page_id", d.docs_page_id);
          if (d.docs_book_slug) setInputValue("docs_book_slug", d.docs_book_slug);
          if (d.docs_page_slug) setInputValue("docs_page_slug", d.docs_page_slug);
          if (d.external_id != null) setInputValue("external_id", d.external_id);
          if (d.source) setInputValue("bind_source", d.source);
          if (d.status) setInputValue("bind_status", d.status);
        })
        .catch(function () {
          showPreview(out, "暂时无法反查，请稍后重试。", "bad");
        })
        .finally(function () {
          setBusy(btn, false);
        });
    }

    btn.addEventListener("click", run);
    input.addEventListener("keydown", function (e) {
      if (e.key === "Enter") {
        e.preventDefault();
        run();
      }
    });
    input.addEventListener("input", function () {
      setFieldBad(input, false);
      clearPreview(out);
    });
  }

  function bindDryRun() {
    var btn = document.querySelector("[data-wpdocs-dry-run]");
    var input = document.getElementById("dry-run-path");
    var out = document.querySelector("[data-dry-run-out]");
    if (!btn || !input) return;

    function run() {
      var v = String(input.value || "").trim();
      if (!v || v.charAt(0) !== "/") {
        showPreview(out, "暂时无法试跳转，请填写以 / 开头的路径。", "bad");
        setFieldBad(input, true);
        input.focus();
        return;
      }
      setFieldBad(input, false);
      setBusy(btn, true);
      clearPreview(out);
      showPreview(out, "试跳转中…", "");
      fetch(root + "/redirects/dry-run?path=" + encodeURIComponent(v), {
        credentials: "same-origin",
        headers: headers(),
      })
        .then(function (r) {
          return r.json().then(function (data) {
            return { ok: r.ok, data: data };
          });
        })
        .then(function (res) {
          // Decision::preview uses HTTP codes: 301 / 410 / reserved / none / skip.
          var action = String((res.data && res.data.action) || "none");
          if (action === "301" || action === "matched") {
            showPreview(
              out,
              "已匹配 · 301 → 文档页 #" +
                (res.data.page_id || 0) +
                "（不写命中）",
              "ok"
            );
          } else if (action === "410" || action === "gone") {
            showPreview(out, "已下线 · 410（不写命中）", "ok");
          } else if (action === "reserved") {
            showPreview(out, "保留路径 · 不跳转", "bad");
          } else if (action === "skip") {
            showPreview(out, "待处理 / 未启用 · 不跳转", "bad");
          } else {
            showPreview(out, "未匹配 · 不写命中", "bad");
          }
        })
        .catch(function () {
          showPreview(out, "暂时无法试跳转，请稍后重试。", "bad");
        })
        .finally(function () {
          setBusy(btn, false);
        });
    }

    btn.addEventListener("click", run);
    input.addEventListener("keydown", function (e) {
      if (e.key === "Enter") {
        e.preventDefault();
        run();
      }
    });
    input.addEventListener("input", function () {
      setFieldBad(input, false);
      clearPreview(out);
    });
  }

  function bindFormValidate() {
    var forms = document.querySelectorAll(".wenpai-app form[method='post']");
    for (var i = 0; i < forms.length; i++) {
      (function (form) {
        if (form.classList.contains("wpdocs-inline-form")) return;

        form.addEventListener("submit", function (e) {
          var postId = form.querySelector("#wp_post_id");
          var path = form.querySelector("#wp_path");
          var pageId = form.querySelector("#docs_page_id");
          var status = form.querySelector("#redir_status");
          var bad = false;

          if (postId) {
            var pv = String(postId.value || "").trim();
            if (!pv || Number(pv) < 1) {
              setFieldBad(postId, true);
              bad = true;
              postId.focus();
            } else {
              setFieldBad(postId, false);
            }
          }

          if (path) {
            var xv = String(path.value || "").trim();
            if (!xv || xv.charAt(0) !== "/") {
              setFieldBad(path, true);
              bad = true;
              if (!postId) path.focus();
            } else {
              setFieldBad(path, false);
            }
          }

          if (path && pageId && status) {
            var st = String(status.value || "");
            var pid = Number(String(pageId.value || "0").trim() || "0");
            if (st === "matched" && pid < 1) {
              setFieldBad(pageId, true);
              bad = true;
              if (!path || path.classList.contains("is-invalid") === false) {
                pageId.focus();
              }
            } else {
              setFieldBad(pageId, false);
            }
          }

          if (bad) {
            e.preventDefault();
            return;
          }

          form.classList.add("is-busy");
          var btns = form.querySelectorAll("button, input[type='submit']");
          for (var b = 0; b < btns.length; b++) {
            btns[b].disabled = true;
          }
        });

        var watched = form.querySelectorAll("#wp_post_id, #wp_path, #docs_page_id, #redir_status");
        for (var w = 0; w < watched.length; w++) {
          watched[w].addEventListener("input", function () {
            setFieldBad(this, false);
          });
          watched[w].addEventListener("change", function () {
            setFieldBad(this, false);
          });
        }
      })(forms[i]);
    }
  }


  function humanProbeError(raw, code, timeoutSec) {
    var msg = String(raw || "").trim();
    var low = msg.toLowerCase();
    var t = Number(timeoutSec) > 0 ? Number(timeoutSec) : 5;
    if (msg) {
      if (low.indexOf("timed out") !== -1 || low.indexOf("timeout") !== -1 || low.indexOf("curl error 28") !== -1) {
        return "连接超时（" + t + " 秒）";
      }
      if (low.indexOf("could not resolve") !== -1 || low.indexOf("curl error 6") !== -1) {
        return "域名无法解析";
      }
      if (low.indexOf("failed to connect") !== -1 || low.indexOf("connection refused") !== -1 || low.indexOf("curl error 7") !== -1) {
        return "无法连接目标主机";
      }
      if (low.indexOf("ssl") !== -1 || low.indexOf("certificate") !== -1 || low.indexOf("curl error 60") !== -1) {
        return "SSL 证书校验失败";
      }
      if (low.indexOf("curl error") !== -1 || low.indexOf("http_request_failed") !== -1) {
        return "网络请求失败";
      }
    }
    var c = Number(code) || 0;
    if (c >= 500) return "文档站服务异常（HTTP " + c + "）";
    if (c >= 400) return "接口返回异常（HTTP " + c + "）";
    return "连接异常";
  }

  function updateProbeRow(key, detailText, pillText, state) {
    var row = document.querySelector('[data-wpdocs-probe-row="' + key + '"]');
    if (!row) return;
    var desc = row.querySelector(".d");
    if (desc && typeof detailText === "string") {
      desc.textContent = detailText;
    }
    var pill = row.querySelector(".pill");
    if (pill && typeof pillText === "string") {
      pill.textContent = pillText;
      pill.classList.remove("ok", "warn", "bad", "mute");
      if (state) pill.classList.add(state);
    }
  }

  function bindProbeRefresh() {
    var form = document.querySelector("[data-wpdocs-probe-form]");
    var btn = document.querySelector("[data-wpdocs-probe-refresh]");
    if (!form || !btn || typeof window.fetch !== "function") return;

    form.addEventListener("submit", function (e) {
      e.preventDefault();
      if (btn.disabled) return;
      var origLabel = btn.textContent;
      setBusy(btn, true);
      btn.textContent = "探测中…";

      fetch(root + "/status?refresh=1", {
        credentials: "same-origin",
        headers: headers(),
      })
        .then(function (r) {
          return r.json().then(function (data) {
            return { ok: r.ok, data: data };
          });
        })
        .then(function (res) {
          if (!res.ok || !res.data || !res.data.publish) {
            updateProbeRow("summary", "探测请求失败，请稍后重试。", "探测失败", "bad");
            return;
          }
          var pub = res.data.publish;
          var timeoutSec = pub.timeout || 5;
          var fmt = function (item) {
            if (!item) return "尚未探测";
            if (item.skipped) return "已跳过";
            var ms = Number(item.ms) || 0;
            if (item.ok) {
              return item.version
                ? item.version + " · " + ms + "ms"
                : "HTTP " + (item.code || 200) + " · " + ms + "ms";
            }
            var errText = item.human_error || humanProbeError(item.error, item.code, timeoutSec);
            return ms > 0 ? errText + " · " + ms + "ms" : errText;
          };

          var home = pub.home || {};
          var site = pub.sitemap || {};
          var tree = pub.tree || {};
          var api = pub.api || { skipped: true };
          var badN = 0;
          var skipN = 0;

          if (pub.base_url) {
            updateProbeRow("cocobook", pub.base_url, home.ok ? "已连接" : "连接异常", home.ok ? "ok" : "bad");
          }
          updateProbeRow("home", fmt(home), home.ok ? "正常" : "连接异常", home.ok ? "ok" : "bad");
          if (pub.base_url && !home.ok) badN++;

          updateProbeRow("sitemap", fmt(site), site.ok ? "正常" : "连接异常", site.ok ? "ok" : "warn");
          if (pub.base_url && !site.ok) badN++;

          if (tree.skipped) {
            updateProbeRow("tree", "已跳过", "已跳过", "mute");
            skipN++;
          } else {
            updateProbeRow("tree", fmt(tree), tree.ok ? "正常" : "连接异常", tree.ok ? "ok" : "bad");
            if (pub.base_url && !tree.ok) badN++;
          }

          if (api.skipped || !api.configured) {
            updateProbeRow("api", "未配置 Token，搜索与同步不可用", "已跳过", "mute");
            skipN++;
          } else {
            updateProbeRow("api", fmt(api), api.ok ? "已连接" : "连接异常", api.ok ? "ok" : "bad");
            if (!api.ok) badN++;
          }

          var sumText = "逐项探测 · 4 项";
          if (badN > 0) sumText += " · " + badN + " 异常";
          else if (skipN > 0) sumText += " · " + skipN + " 跳过";
          else sumText += " · 全部正常";

          var sumEl = document.querySelector("[data-wpdocs-probe-summary]");
          if (sumEl) sumEl.textContent = sumText;

          var detailsEl = document.querySelector("[data-wpdocs-probe-details]");
          if (detailsEl && badN > 0) detailsEl.open = true;

          updateProbeRow(
            "summary",
            "刚刚完成按需探测（已更新本地缓存快照）",
            badN > 0 ? "部分异常" : "正常",
            badN > 0 ? "warn" : "ok"
          );
        })
        .catch(function () {
          updateProbeRow("summary", "网络请求失败，请检查站点连接后重试。", "探测失败", "bad");
        })
        .finally(function () {
          setBusy(btn, false);
          btn.textContent = origLabel;
        });
    });
  }

  bindFill();
  bindProbeRefresh();
  bindResolve();
  if (typeof window.wpdocsAdminSuggest === "function") {
    window.wpdocsAdminSuggest({
      root: root,
      headers: headers,
      setBusy: setBusy,
      showPreview: showPreview,
      clearPreview: clearPreview,
      setFieldBad: setFieldBad,
      setInputValue: setInputValue,
    });
  }
  bindDryRun();
  bindFormValidate();

  /* Kit depends_on (disable mode) marks inactive panels with
     data-wenpai-dep-disabled; mirror that to `hidden` so they collapse.
     Kit keeps their controls disabled, so inactive panels
     never submit their fields. */
  function syncDepPanels() {
    document
      .querySelectorAll(
        '#wpdocs-settings-form [data-wenpai-depends-mode="disable"]'
      )
      .forEach(function (el) {
        el.hidden = el.hasAttribute("data-wenpai-dep-disabled");
      });
  }

  var depForm = document.getElementById("wpdocs-settings-form");
  if (depForm && "MutationObserver" in window) {
    new MutationObserver(syncDepPanels).observe(depForm, {
      subtree: true,
      attributes: true,
      attributeFilter: ["data-wenpai-dep-disabled"],
    });
  }
  syncDepPanels();

})();
