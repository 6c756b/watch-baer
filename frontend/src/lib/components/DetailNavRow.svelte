<script lang="ts">
  import { link, navigate } from "../router";
  import { browseContext, type BrowseItem } from "../stores/browseContext";
  import { t } from "../i18n";

  let { type, id }: { type: "show" | "movie"; id: number } = $props();

  let items = $derived($browseContext.items);
  let index = $derived(items.findIndex((item) => item.type === type && item.id === id));
  let prevItem = $derived<BrowseItem | null>(index > 0 ? items[index - 1] : null);
  let nextItem = $derived<BrowseItem | null>(index >= 0 && index < items.length - 1 ? items[index + 1] : null);
  // Passed explicitly into use:link (not just the href attribute) so Svelte re-invokes the
  // action's update() whenever it changes -- this same <a> stays mounted across Previous/Next
  // clicks (only prevItem/nextItem's *value* changes, the {#if} block itself doesn't toggle),
  // and the link action otherwise only reads href once, at mount.
  let prevHref = $derived(prevItem ? `/${prevItem.type}/${prevItem.id}` : "");
  let nextHref = $derived(nextItem ? `/${nextItem.type}/${nextItem.id}` : "");
</script>

<div class="row space-between detail-nav">
  <button type="button" class="detail-nav-link" onclick={() => navigate($browseContext.sourcePath)}>
    ← {$t("detail.back")}
  </button>
  {#if prevItem || nextItem}
    <div class="row gap-m">
      {#if prevItem}
        <a href={prevHref} use:link={prevHref} class="detail-nav-link">‹ {$t("detail.previous")}</a>
      {/if}
      {#if nextItem}
        <a href={nextHref} use:link={nextHref} class="detail-nav-link">{$t("detail.next")} ›</a>
      {/if}
    </div>
  {/if}
</div>

<style>
  .detail-nav-link {
    display: inline-flex;
    align-items: center;
    gap: var(--space-xs);
    background: none;
    border: none;
    padding: 0;
    color: var(--text-muted);
    text-decoration: none;
    font-size: 0.9rem;
    cursor: pointer;
  }

  .detail-nav-link:hover {
    color: var(--text);
  }
</style>
