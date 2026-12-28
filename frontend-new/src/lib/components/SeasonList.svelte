<script lang="ts">
  import { untrack } from "svelte";
  import { unwatchEpisode, watchEpisodes } from "#lib/api/watched.ts";
  import type { EpisodeRef, LibraryItem, TitleDetail } from "#lib/api/types.ts";
  import { setSeasonCollected } from "#lib/api/title.ts";
  import { shortDate } from "#lib/format.ts";
  import { t } from "#lib/i18n/index.svelte.ts";
  import { airDates, isOut, nextOpen, refKey } from "#lib/progress.ts";
  import { tickEpisodes } from "#lib/tick.ts";
  import Dialog from "./Dialog.svelte";
  import Icon from "./Icon.svelte";

  let { item, detail }: { item: LibraryItem; detail: TitleDetail } = $props();
  const seasons = $derived(detail.seasons);

  const dates = $derived(airDates(item));
  const episodes = $derived(
    seasons.flatMap((season) =>
      season.episodes.map((episode) => {
        const ref: EpisodeRef = { season: season.number, number: episode.number };
        const firstAired = dates.get(refKey(ref)) ?? null;
        // Watched ones count as aired, TMDB does not know every date.
        return { ...episode, ref, firstAired, out: episode.watched || isOut(firstAired) };
      }),
    ),
  );

  // Only decided once: ticking the last episode must not fold the season away under the pointer.
  const opened = $state<Record<number, boolean>>(untrack(() => ({ [nextOpen(item)?.season ?? -1]: true })));

  type Question = { earlier: EpisodeRef[]; wanted: EpisodeRef[]; season: number | null };
  let question = $state<Question | null>(null);
  let asking = $state(false);

  const openOnes = (list: typeof episodes) => list.filter((episode) => episode.out && !episode.watched).map((episode) => episode.ref);

  /** `season` is set when the whole season was ticked. */
  function request(wanted: EpisodeRef[], season: number | null) {
    const first = episodes.findIndex((episode) => refKey(episode.ref) === refKey(wanted[0]));
    const before = season === null ? episodes.slice(0, first) : episodes.filter((episode) => episode.ref.season < season);
    const earlier = openOnes(before);
    if (!earlier.length) return tick(wanted, season);
    question = { earlier, wanted, season };
    asking = true;
  }

  function tick(refs: EpisodeRef[], season: number | null) {
    if (season === null) tickEpisodes(item, refs);
    else watchEpisodes(item, refs, t("watched.season", { title: item.title, season }));
  }

  function answer(all: boolean) {
    asking = false;
    if (!question) return;
    const { earlier, wanted, season } = question;
    if (all) tickEpisodes(item, [...earlier, ...wanted]);
    else tick(wanted, season);
  }

  function toggle(episode: (typeof episodes)[number]) {
    if (episode.watched) unwatchEpisode(item, episode.ref, t("watched.open", { title: item.title, ...episode.ref }));
    else request([episode.ref], null);
  }
</script>

{#each seasons as season (season.number)}
  {const own = $derived(episodes.filter((episode) => episode.ref.season === season.number))}
  {const out = $derived(own.filter((episode) => episode.out))}
  {const open = $derived(openOnes(own))}
  {const collected = $derived(detail.collectedSeasons.includes(season.number))}
  <!-- The tick lies on top of the heading instead of inside: a button in a button is not reliable. -->
  <div class="season">
    <button
      class="tick"
      type="button"
      aria-pressed={out.length > 0 && !open.length}
      aria-label={t("detail.seasonTick", { n: season.number })}
      disabled={!open.length}
      onclick={() => request(open, season.number)}
    >
      <Icon name="check" />
    </button>
    <details bind:open={opened[season.number]}>
      <summary>
        {t("detail.season", { n: season.number })}<Icon name="chevron" />
        <span class="grow"></span><span class="muted">{out.length - open.length}/{out.length}</span>
      </summary>
      {#if opened[season.number]}
        {#if season.overview}<p class="muted">{season.overview}</p>{/if}
        <ul class="list">
          {#each own as episode (episode.number)}
            <li>
              <button
                class="tick"
                type="button"
                aria-pressed={episode.watched}
                aria-label={t("detail.episodeTick", { n: episode.number })}
                disabled={!episode.out}
                onclick={() => toggle(episode)}
              >
                <Icon name="check" />
              </button>
              <span class="number">{episode.number}</span>
              <span class="grow">{episode.title ?? t("detail.episode", { n: episode.number })}</span>
              <span class="muted">{episode.firstAired ? shortDate(episode.firstAired) : t("detail.noDate")}</span>
            </li>
          {/each}
        </ul>
        {#if own.some((episode) => !episode.watched)}
          <button
            class={["btn", { on: collected }]}
            type="button"
            onclick={() => setSeasonCollected(item, detail, season.number, !collected)}
          >
            <Icon name={collected ? "check" : "plus"} />{t(collected ? "collection.seasonOn" : "collection.seasonOff")}
          </button>
        {/if}
      {/if}
    </details>
  </div>
{/each}

<Dialog bind:open={asking} title={t("confirm.earlierTitle")} class="sheet">
  <p>{question?.earlier.length === 1 ? t("confirm.earlierOne") : t("confirm.earlierMany", { n: question?.earlier.length ?? 0 })}</p>
  <div class="row foot">
    <button class="btn" type="button" onclick={() => answer(false)}>
      {t(question?.season == null ? "confirm.onlyEpisode" : "confirm.onlySeason")}
    </button>
    <button class="btn btn-primary grow" type="button" onclick={() => answer(true)}>{t("confirm.all")}</button>
  </div>
</Dialog>
