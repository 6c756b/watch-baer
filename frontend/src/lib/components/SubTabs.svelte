<script lang="ts">
  // Second-level navigation inside a section (Shows/Movies) -- real links, so each tab has its
  // own URL and the detail page's Back button returns to the right one.
  import { link, currentPath } from "../router";
  import { t } from "../i18n";

  let { tabs }: { tabs: { href: string; key: string }[] } = $props();
</script>

<nav class="row gap-s wrap" aria-label={$t("nav.subTabs")}>
  {#each tabs as tab (tab.href)}
    <a
      href={tab.href}
      use:link
      class="btn {$currentPath === tab.href ? 'btn-primary' : 'btn-secondary'}"
      aria-current={$currentPath === tab.href ? "page" : undefined}
    >
      {$t(tab.key)}
    </a>
  {/each}
</nav>
