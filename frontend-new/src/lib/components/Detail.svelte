<script lang="ts">
  import { setCanceled } from "#lib/api/title.ts";
  import { watchMovie } from "#lib/api/watched.ts";
  import type { LibraryItem, TitleDetail } from "#lib/api/types.ts";
  import { ago, episodeTitle, genreName, shortDate, stateName, statusName } from "#lib/format.ts";
  import { t } from "#lib/i18n/index.svelte.ts";
  import { isUnwatched, nextOpen } from "#lib/progress.ts";
  import { tickNext } from "#lib/tick.ts";
  import Actions from "./Actions.svelte";
  import Extras from "./Extras.svelte";
  import Icon from "./Icon.svelte";
  import Offers from "./Offers.svelte";
  import Picture from "./Picture.svelte";
  import QueryState, { type QueryLike } from "./QueryState.svelte";
  import Rating from "./Rating.svelte";
  import RatingDialog from "./RatingDialog.svelte";
  import SeasonList from "./SeasonList.svelte";

  /** `known`: the title is in the library. Others are shown live from TMDB. */
  let { item, known, title }: { item: LibraryItem; known: boolean; title: QueryLike & { data: TitleDetail | undefined } } = $props();

  const next = $derived(nextOpen(item));
  const announced = $derived(next ? null : item.progress?.nextEpisode?.firstAired);
  const detail = $derived(title.data);

  const facts = $derived([
    item.year,
    item.type === "show" ? item.status && statusName(item.status) : t("type.movie"),
    ...item.genres.map(genreName),
  ]);
  const standing = $derived([
    known ? stateName(item) : t("state.unknown"),
    item.available && t("library.available"),
    item.lastWatchedAt && t("watching.lastSeen", { when: ago(item.lastWatchedAt) }),
    item.state === "waiting" && announced && t("detail.next", { date: shortDate(announced) }),
  ]);
  const production = $derived([
    detail?.network,
    detail?.runtime && t("detail.minutes", { n: detail.runtime }),
    detail?.certification && t("detail.age", { n: detail.certification }),
  ]);
  const list = (parts: unknown[]) => parts.filter(Boolean).join(", ");
</script>

<Picture {item} kind="hero" />
<div class="body">
  <div class="columns">
    <div class="stack">
      <h2>{item.title}</h2>
      {#if known || item.voteAverage}
        <div class="row wrap links">
          {#if known}<RatingDialog {item} />{/if}<Rating {item} full />
        </div>
      {/if}
      <p class="muted">{list(facts)}</p>
      <p class="muted">{list(standing)}</p>
      {#if next}
        <div class="stack one-column">{@render tick()}</div>
      {:else if item.type === "movie" && item.state !== "done"}
        <button class="card" type="button" onclick={() => watchMovie(item)}>
          <span class="grow">
            <span class="muted">{t("detail.unwatched")}</span>
            <span class="clip">{t("detail.watchMovie")}</span>
          </span>
          <span class="check"><Icon name="check" /></span>
        </button>
      {/if}
      {#if detail}
        <Actions {item} {detail} {known} />
        {#if item.type === "show"}{@render about(detail)}{/if}
      {/if}
    </div>
    <div>
      {#if next}<div class="stack two-columns">{@render tick()}</div>{/if}
      <QueryState query={title}>
        {#if detail && item.type === "movie"}
          <div class="stack">{@render about(detail)}</div>
        {:else if detail && known}
          <!-- Just added: the seasons and the list of episodes arrive with the next answers. -->
          {#if detail.inLibrary && (item.episodes.length || !detail.seasons.length)}<SeasonList {item} {detail} />{:else}<p class="muted">
              {t("common.loading")}
            </p>{/if}
        {:else}
          <p class="muted">{t("detail.previewHint")}</p>
        {/if}
      </QueryState>
    </div>
  </div>
  {#if detail}<Extras {item} {detail} />{/if}
  <!-- Rarely needed, so it comes last. A finished show has nothing left to stop. -->
  {#if known && item.type === "show" && !isUnwatched(item) && item.state !== "done"}
    <button class="link" type="button" onclick={() => setCanceled(item, !item.progress?.hidden)}>
      {t(item.progress?.hidden ? "show.resume" : "show.cancel")}
    </button>
  {/if}
</div>

<!-- Belongs to the seasons. In one column they are below the description, too far down for daily use. -->
{#snippet tick()}
  {#if next}
    <button class="card" type="button" onclick={(event) => tickNext(item, event)}>
      <span class="grow">
        <span class="muted">{t("detail.upNext")}</span>
        <span class="clip"><span class="accent">S{next.season} E{next.number}</span> {episodeTitle(next.title, next.number)}</span>
      </span>
      <span class="check"><Icon name="check" /><span class="unseen">{t("detail.tick")}</span></span>
    </button>
  {/if}
{/snippet}

{#snippet about(detail: TitleDetail)}
  {#if detail.overview}<p>{detail.overview}</p>{/if}
  {#if list(production)}<p class="muted">{list(production)}</p>{/if}
  <Offers {item} />
{/snippet}
