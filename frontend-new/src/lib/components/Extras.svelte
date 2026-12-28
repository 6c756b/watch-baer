<script lang="ts">
  import { createQuery } from "@tanstack/svelte-query";
  import { castQuery, keywordsQuery, relatedQuery, seriesQuery } from "#lib/api/extras.ts";
  import { libraryQuery } from "#lib/api/queries.ts";
  import type { LibraryItem, TitleDetail, TitleResult } from "#lib/api/types.ts";
  import { stateName } from "#lib/format.ts";
  import { t } from "#lib/i18n/index.svelte.ts";
  import { findItem, keyOf } from "#lib/library.ts";
  import Strip, { type Tile } from "./Strip.svelte";

  let { item, detail }: { item: LibraryItem; detail: TitleDetail } = $props();

  const key = $derived(keyOf(item));
  const library = createQuery(() => libraryQuery);
  const cast = createQuery(() => castQuery(item.type, item.id));
  const related = createQuery(() => relatedQuery(item.type, item.id));
  const keywords = createQuery(() => keywordsQuery(item.type, item.id));
  const series = createQuery(() => ({ ...seriesQuery(detail.tmdbCollection?.id ?? 0), enabled: !!detail.tmdbCollection }));

  type Query = { data: TitleResult[] | undefined; isError: boolean };
  /** These sections are extras: if one fails, it is left out instead of showing an error. */
  function titles({ data, isError }: Query): Tile[] | undefined {
    if (isError) return [];
    return data?.map((title) => {
      const own = findItem(library.data, keyOf(title));
      const state = own && (own.state || own.progress?.hidden) ? stateName(own) : "";
      return { key: keyOf(title), name: title.title, note: [title.year, state].filter(Boolean).join(", "), image: title.posterUrl };
    });
  }

  const people = $derived(
    cast.isError
      ? []
      : cast.data?.map((entry) => ({ key: `person-${entry.personId}`, name: entry.name, note: entry.character, image: entry.photoUrl })),
  );
  const tmdbType = $derived(item.type === "show" ? "tv" : "movie");
</script>

{#if detail.tmdbCollection}<Strip
    id="{key}-series"
    title={t("detail.series", { name: detail.tmdbCollection.name })}
    tiles={titles(series)}
  />{/if}
<Strip id="{key}-cast" title={t("detail.cast")} tiles={people} />
<Strip id="{key}-related" title={t(`detail.related.${item.type}`)} tiles={titles(related)} />
<section>
  {#if keywords.data?.length}<p class="muted">{keywords.data.map((keyword) => keyword.name).join(", ")}</p>{/if}
  <p class="row wrap links">
    <a class="link" href="https://www.themoviedb.org/{tmdbType}/{item.id}" target="_blank" rel="noopener">{t("detail.onTmdb")}</a>
    {#if detail.imdbId}<a class="link" href="https://www.imdb.com/title/{detail.imdbId}/" target="_blank" rel="noopener">
        {t("detail.onImdb")}
      </a>{/if}
  </p>
</section>
