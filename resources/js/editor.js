import {RichTextEditor, sanitizeEditorHtml} from "/assets/rich-text-editor.js?v=3";

const fields = ["title", "slug", "excerpt", "content", "featured_media_id", "status"];
const draftKey = (user, post) => `rea:blog:${user}:${post}`;

function clearRevision(key, revision) {
  if (revision && JSON.parse(localStorage.getItem(key))?.revision === revision) {
    localStorage.removeItem(key);
  }
}

// Only the successful POST redirect carries the submitted revision.
const saved = location.hash.match(/^#saved=(\d+)\.([a-f0-9]{32})$/);
const list = document.querySelector("section[data-blog-user]");
if (list && saved) {
  try {
    clearRevision(draftKey(list.dataset.blogUser, saved[1]), saved[2]);
  } catch {
    // Storage may be disabled or corrupt. The server save still succeeded.
  }
  history.replaceState(history.state, "", location.pathname + location.search);
}

function enableDrafts(editor) {
  const {form, source, surface} = editor;
  const key = draftKey(form.dataset.blogUser, form.dataset.blogPost);
  const controls = form.elements;
  const revision = controls._draft_revision;
  const status = form.querySelector("[data-draft-status]");
  const discard = form.querySelector("[data-draft-discard]");
  const snapshot = () => Object.fromEntries(fields.map(name => [name, controls[name].value]));
  const original = snapshot();
  const unavailable = () => {
    status.textContent = "Local backup unavailable. Save your post before leaving.";
  };

  function restore(values, html) {
    for (const name of fields) {
      const control = controls[name];
      if (control.options && ![...control.options].some(option => option.value === values[name])) continue;
      control.value = values[name];
    }
    surface.innerHTML = sanitizeEditorHtml(values.content);
    if (html) {
      editor.setMode("html");
      source.value = values.content; // Keep unfinished markup in the plain text area.
    } else {
      source.value = surface.innerHTML;
    }
  }

  try {
    const draft = JSON.parse(localStorage.getItem(key));
    if (draft && fields.every(name => typeof draft[name] === "string")
        && /^[a-f0-9]{32}$/.test(draft.revision)) {
      restore(draft, draft.html === true);
      revision.value = draft.revision;
      status.textContent = "Restored unsaved changes from this browser.";
      discard.hidden = false;
    }
  } catch {
    unavailable();
  }

  function clear() {
    clearRevision(key, revision.value);
    revision.value = "";
    status.textContent = "";
    discard.hidden = true;
  }

  function backup(event) {
    if (!fields.includes(event.target.name)) return;
    try {
      const values = snapshot();
      if (fields.every(name => values[name] === original[name])) {
        clear();
        return;
      }
      const token = Array.from(crypto.getRandomValues(new Uint8Array(16)),
        byte => byte.toString(16).padStart(2, "0")).join("");
      localStorage.setItem(key, JSON.stringify({...values, html: editor.mode === "html", revision: token}));
      revision.value = token;
      status.textContent = "Unsaved changes backed up in this browser.";
      discard.hidden = false;
    } catch {
      unavailable();
    }
  }

  form.addEventListener("input", backup);
  discard.addEventListener("click", () => {
    if (!confirm("Discard the unsaved changes in this browser?")) return;
    try {
      clear();
      location.reload();
    } catch {
      unavailable();
    }
  });
}

for (const root of document.querySelectorAll("[data-rich-text-editor]")) {
  const editor = new RichTextEditor(root);
  editor.init();
  if (editor.form?.matches("[data-blog-form]")) enableDrafts(editor);
}
