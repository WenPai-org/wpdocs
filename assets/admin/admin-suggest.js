(function () {
  "use strict";

  window.wpdocsAdminSuggest = function (ctx) {
    var root = ctx.root;
    var headers = ctx.headers;
    var setBusy = ctx.setBusy;
    var showPreview = ctx.showPreview;
    var clearPreview = ctx.clearPreview;
    var setFieldBad = ctx.setFieldBad;
    var setInputValue = ctx.setInputValue;

    var btn = document.querySelector("[data-wpdocs-suggest]");
    var input = document.getElementById("wpdocs-suggest-q");
    var out = document.querySelector("[data-suggest-out]");
    var msg = document.querySelector("[data-suggest-msg]");
    if (!btn || !input || !out) return;

    /* Kit .wenpai-suggest contract: ul.wenpai-suggest__list > li >
       button.wenpai-suggest__item (+ .wenpai-suggest__meta). Kit JS owns
       ArrowUp/Down .is-active, Enter-to-pick and Esc; we only fill items. */
    function renderItems(items) {
      var list = out.querySelector(".wenpai-suggest__list");
      if (list) {
        list.innerHTML = "";
      } else {
        out.innerHTML = "";
        list = document.createElement("ul");
        list.className = "wenpai-suggest__list";
        out.appendChild(list);
      }
      if (!items || !items.length) {
        out.hidden = true;
        showPreview(msg, "没有匹配的文档页。", "bad");
        return;
      }
      out.hidden = false;
      clearPreview(msg);
      for (var i = 0; i < items.length; i++) {
        (function (item) {
          var li = document.createElement("li");
          var pick = document.createElement("button");
          pick.type = "button";
          pick.className = "wenpai-suggest__item";
          var book = item.docs_book_slug || "";
          var slug = item.docs_page_slug || "";
          var title = item.title || slug || "#" + (item.docs_page_id || 0);
          pick.appendChild(
            document.createTextNode(
              title +
                " · " +
                (book ? book + "/" : "") +
                slug +
                " · #" +
                (item.docs_page_id || 0)
            )
          );
          var meta = document.createElement("span");
          meta.className = "wenpai-suggest__meta";
          meta.textContent = book ? book + "/" + slug : slug;
          pick.appendChild(meta);
          pick.addEventListener("click", function () {
            if (item.docs_page_id != null) {
              setInputValue("docs_page_id", item.docs_page_id);
            }
            if (item.docs_book_slug) {
              setInputValue("docs_book_slug", item.docs_book_slug);
            }
            if (item.docs_page_slug) {
              setInputValue("docs_page_slug", item.docs_page_slug);
            }
            out.hidden = true;
            showPreview(
              msg,
              "已填入 #" +
                (item.docs_page_id || 0) +
                " · " +
                (item.docs_book_slug || "") +
                "/" +
                (item.docs_page_slug || ""),
              "ok"
            );
          });
          li.appendChild(pick);
          list.appendChild(li);
        })(items[i]);
      }
    }

    function run() {
      var v = String(input.value || "").trim();
      if (!v) {
        showPreview(msg, "请填写搜索关键词。", "bad");
        setFieldBad(input, true);
        input.focus();
        return;
      }
      setFieldBad(input, false);
      setBusy(btn, true);
      out.hidden = true;
      clearPreview(msg);
      showPreview(msg, "搜索中…", "");
      fetch(
        root +
          "/suggest?q=" +
          encodeURIComponent(v) +
          "&count=12&type=page",
        {
          credentials: "same-origin",
          headers: headers(),
        }
      )
        .then(function (r) {
          return r.json().then(function (data) {
            return { ok: r.ok, status: r.status, data: data };
          });
        })
        .then(function (res) {
          if (!res.ok) {
            var code = (res.data && (res.data.code || res.data.error)) || "";
            if (res.status === 503 || code === "wpdocs_no_token") {
              showPreview(
                msg,
                "未配置 Token（WPDOCS_TOKEN_ID / SECRET），无法搜索。",
                "bad"
              );
              return;
            }
            showPreview(msg, "搜索失败，请稍后重试。", "bad");
            return;
          }
          renderItems((res.data && res.data.items) || []);
        })
        .catch(function () {
          showPreview(msg, "暂时无法搜索，请稍后重试。", "bad");
        })
        .finally(function () {
          setBusy(btn, false);
        });
    }

    btn.addEventListener("click", run);
    input.addEventListener("keydown", function (e) {
      if (e.key === "Enter") {
        /* Kit JS picks the .is-active suggestion on Enter; only search when
           the dropdown has no active item. */
        var active = out.querySelector(".wenpai-suggest__list li.is-active");
        if (active && !out.hidden) {
          return;
        }
        e.preventDefault();
        run();
      }
    });
    input.addEventListener("input", function () {
      setFieldBad(input, false);
    });
  
  };
})();
