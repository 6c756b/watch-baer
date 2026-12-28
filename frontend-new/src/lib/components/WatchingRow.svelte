<script lang="ts">
  import type { LibraryItem } from "#lib/api/types.ts";
  import { ago, episodeTitle } from "#lib/format.ts";
  import { t } from "#lib/i18n/index.svelte.ts";
  import { keyOf } from "#lib/library.ts";
  import { nextOpen } from "#lib/progress.ts";
  import { tickNext } from "#lib/tick.ts";
  import Icon from "./Icon.svelte";
  import Picture from "./Picture.svelte";
  import OpenLink from "./OpenLink.svelte";

  let { item, current }: { item: LibraryItem; current: boolean } = $props();

  const next = $derived(nextOpen(item));
  const open = $derived(item.progress?.open ?? 0);
</script>

<li class={{ current }} data-key={keyOf(item)}>
  <Picture {item} kind="still" />
  <div class="grow">
    <h2 class="clip"><OpenLink key={keyOf(item)}>{item.title}</OpenLink></h2>
    {#if next}<p class="clip"><span class="accent">S{next.season} E{next.number}</span> {episodeTitle(next.title, next.number)}</p>{/if}
    <p class="muted clip">
      {open === 1 ? t("watching.last") : t("watching.open", { n: open })}{#if item.lastWatchedAt}<span class="wide">
          , {t("watching.lastSeen", { when: ago(item.lastWatchedAt) })}
        </span>{/if}
    </p>
  </div>
  {#if next}
    <button
      class="check"
      type="button"
      aria-label={t("watching.tick", { title: item.title, season: next.season, number: next.number })}
      onclick={(event) => tickNext(item, event)}
    >
      <Icon name="check" />
    </button>
  {/if}
</li>
