<?php

// Run as a router with php -S 127.0.0.1:8181 -t public tests/js/blog-drafts-browser.php
declare(strict_types=1);

if (PHP_SAPI !== 'cli-server') {
    exit;
}
if (str_starts_with($_SERVER['REQUEST_URI'], '/assets/')) {
    return false;
}

require __DIR__ . '/../../vendor/autoload.php';
$escape = static fn ($value) => htmlspecialchars((string) $value, ENT_QUOTES);
$blogUserId = 71;
$csrfToken = 'test-token';
$media = [['id' => 5, 'original_name' => 'Image', 'alt_text' => '']];
$post = null;
$posts = [];
?>
<!doctype html><meta charset="utf-8">
<main></main>
<template id="editor"><?php require __DIR__ . '/../../resources/views/cms/blog/editor.php'; ?></template>
<template id="list"><?php require __DIR__ . '/../../resources/views/cms/blog/index.php'; ?></template>
<script type="module">
const main = document.querySelector("main");
let page = 0;
async function openPage(user = 71, post = 0, saved = "") {
  main.innerHTML = document.getElementById(saved ? "list" : "editor").innerHTML;
  const root = main.querySelector("[data-blog-user]");
  root.dataset.blogUser = user;
  root.dataset.blogPost = post;
  if (post && !saved) root.elements.title.value = "Published title";
  location.hash = saved;
  await import("/assets/editor.js?test=" + ++page);
  return root;
}
function check(ok, message) {
  if (!ok) throw new Error(message);
}
try {
  let form = await openPage();
  const values = {
    title: "My post", slug: "my-slug", excerpt: "Introduction", status: "published", featured_media_id: "5"
  };
  for (const [name, value] of Object.entries(values)) {
    form.elements[name].value = value;
    form.elements[name].dispatchEvent(new Event("input", {bubbles: true}));
  }
  const surface = form.querySelector("[data-editor-surface]");
  surface.innerHTML = "<p>Some <strong>content</strong></p>";
  surface.dispatchEvent(new Event("input", {bubbles: true}));
  const revision = form.elements._draft_revision.value;
  check(revision, "Missing revision");
  check(!localStorage.getItem("rea:blog:71:0").includes("test-token"), "Stored CSRF token");
  form.dispatchEvent(new Event("submit")); // No success redirect, as with an expired session.
  check(!(await openPage(72)).elements.title.value, "Wrong user");
  check((await openPage(71, 2)).elements.title.value === "Published title", "Wrong post");
  form = await openPage();
  for (const [name, value] of Object.entries(values)) check(form.elements[name].value === value, name);
  check(form.querySelector("[data-editor-surface]").innerHTML === surface.innerHTML, "Formatted content");
  form.querySelector('[data-editor-mode="html"]').click();
  const raw = "<p>unfinished <em";
  form.elements.content.value = raw;
  form.elements.content.dispatchEvent(new Event("input", {bubbles: true}));
  await openPage(71, 0, "saved=0." + revision);
  form = await openPage();
  check(form.elements.content.value === raw && !form.elements.content.hidden, "Newer HTML draft lost");
  await openPage(71, 0, "saved=0." + form.elements._draft_revision.value);
  check(!(await openPage()).elements.title.value, "Saved draft was restored");
  form = await openPage(71, 2);
  form.elements.title.value = "Revised title";
  form.elements.title.dispatchEvent(new Event("input", {bubbles: true}));
  form = await openPage(71, 2);
  check(form.elements.title.value === "Revised title", "Existing post edit");
  form.elements.title.value = "Published title";
  form.elements.title.dispatchEvent(new Event("input", {bubbles: true}));
  check(!localStorage.getItem("rea:blog:71:2"), "Reverted edits left a draft");
  document.body.dataset.result = "PASS";
} catch (error) {
  document.body.dataset.result = "FAIL " + error.message;
}
</script>
