<script lang="ts">
  import { genreName } from "#lib/format.ts";
  import { locale, t } from "#lib/i18n/index.svelte.ts";
  import { defaultDirection, type FilterName, type Filters, SORTS } from "#lib/library.ts";
  import Dialog from "./Dialog.svelte";

  type Props = {
    open: boolean;
    filters: Filters;
    genres: string[];
    count: number;
    set: (change: Partial<Filters>) => void;
    reset: () => void;
  };
  let { open = $bindable(), filters, genres, count, set, reset }: Props = $props();

  const picked = $derived(filters.genre.split(",").filter(Boolean));
  const sorted = $derived([...genres].sort((a, b) => genreName(a).localeCompare(genreName(b), locale.current)));

  function toggleGenre(genre: string) {
    set({ genre: (picked.includes(genre) ? picked.filter((entry) => entry !== genre) : [...picked, genre]).join(",") });
  }
</script>

{#snippet group(label: string, name: FilterName, options: [value: string, label: string][], current = filters[name])}
  <div role="group" aria-label={label}>
    <p class="label">{label}</p>
    <div class="choices">
      {#each options as [value, text] (value)}
        <button
          type="button"
          aria-pressed={current === value}
          onclick={() => set(name === "sort" ? { sort: value, dir: "" } : { [name]: value })}
        >
          {text}
        </button>
      {/each}
    </div>
  </div>
{/snippet}

{#snippet year(name: "from" | "to")}
  <label class="field grow">
    <input
      type="number"
      min="1900"
      max="2100"
      inputmode="numeric"
      placeholder={t(`filter.${name}`)}
      aria-label="{t('filter.year')} {t(`filter.${name}`)}"
      value={filters[name]}
      oninput={(event) => set({ [name]: event.currentTarget.value })}
    />
  </label>
{/snippet}

<Dialog bind:open title={t("filter.title")} class="sheet">
  {@render group(
    t("filter.sort"),
    "sort",
    SORTS.map((sort) => [sort, t(`sort.${sort}`)]),
  )}
  {@render group(
    t("filter.direction"),
    "dir",
    [
      ["asc", t("filter.asc")],
      ["desc", t("filter.desc")],
    ],
    filters.dir || defaultDirection(filters.sort),
  )}
  {@render group(t("filter.available"), "available", [
    ["", t("filter.any")],
    ["yes", t("filter.availableYes")],
    ["no", t("filter.availableNo")],
  ])}
  {@render group(t("filter.status"), "status", [
    ["", t("filter.any")],
    ["running", t("filter.running")],
    ["ended", t("filter.ended")],
  ])}
  {@render group(t("filter.rating"), "rating", [
    ["", t("filter.any")],
    ...["6", "7", "8", "9", "10"].map((n): [string, string] => [n, n === "10" ? n : t("filter.ratingFrom", { n })]),
  ])}
  <div role="group" aria-label={t("filter.year")}>
    <p class="label">{t("filter.year")}</p>
    <div class="row">{@render year("from")}{@render year("to")}</div>
  </div>
  <div role="group" aria-label={t("filter.genre")}>
    <p class="label">{t("filter.genre")}</p>
    <div class="choices">
      {#each sorted as genre (genre)}
        <button type="button" aria-pressed={picked.includes(genre)} onclick={() => toggleGenre(genre)}>{genreName(genre)}</button>
      {/each}
    </div>
  </div>
  <div class="row foot">
    <button class="btn" type="button" onclick={reset}>{t("filter.reset")}</button>
    <button class="btn btn-primary grow" type="button" onclick={() => (open = false)}>{t("filter.show", { n: count })}</button>
  </div>
</Dialog>
