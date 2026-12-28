<script lang="ts">
  import { createQuery } from "@tanstack/svelte-query";
  import { creditsQuery, personQuery } from "#lib/api/extras.ts";
  import { shortDate } from "#lib/format.ts";
  import { t } from "#lib/i18n/index.svelte.ts";
  import { keyOf } from "#lib/library.ts";
  import Picture from "./Picture.svelte";
  import QueryState from "./QueryState.svelte";
  import ResultRow from "./ResultRow.svelte";

  let { id }: { id: number } = $props();

  const person = createQuery(() => personQuery(id));
  const credits = createQuery(() => creditsQuery(id));
  const born = $derived([person.data?.birthday && shortDate(person.data.birthday), person.data?.birthplace].filter(Boolean).join(", "));
</script>

<div class="body">
  <QueryState query={person}>
    {#if person.data}
      <div class="columns">
        <div class="stack">
          <div class="portrait"><Picture item={{ posterUrl: person.data.photoUrl }} kind="tile" /></div>
          <h2>{person.data.name}</h2>
          {#if born}<p class="muted">{born}</p>{/if}
          <p class="note">{person.data.biography ?? t("person.noBiography")}</p>
        </div>
        <div>
          <h3>{t("person.credits")}</h3>
          <QueryState query={credits}>
            <ul class="list dense">
              {#each credits.data ?? [] as result (keyOf(result))}<ResultRow {result} inside />{/each}
            </ul>
          </QueryState>
        </div>
      </div>
    {/if}
  </QueryState>
</div>
