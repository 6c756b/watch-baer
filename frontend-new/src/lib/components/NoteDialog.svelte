<script lang="ts">
  import { saveNote } from "#lib/api/title.ts";
  import type { LibraryItem } from "#lib/api/types.ts";
  import { t } from "#lib/i18n/index.svelte.ts";
  import Dialog from "./Dialog.svelte";
  import Icon from "./Icon.svelte";

  let { item, note }: { item: LibraryItem; note: string | null } = $props();
  let open = $state(false);
  let draft = $state("");

  function edit() {
    draft = note ?? "";
    open = true;
  }

  function submit(event: SubmitEvent) {
    event.preventDefault();
    open = false;
    if (draft.trim() !== (note ?? "")) saveNote(item, draft);
  }
</script>

{#if note}
  <div class="box">
    <p class="muted">{t("note.label")}</p>
    <p class="note">{note}</p>
    <button class="icon-btn" type="button" aria-label={t("note.edit")} onclick={edit}><Icon name="edit" /></button>
  </div>
{:else}
  <button class="link" type="button" onclick={edit}>{t("note.add")}</button>
{/if}

<Dialog bind:open title={t("note.title")} class="sheet">
  <form class="stack" onsubmit={submit}>
    <label class="field">
      <textarea rows="5" maxlength="1000" bind:value={draft} placeholder={t("note.placeholder")} aria-label={t("note.title")}></textarea>
    </label>
    <div class="row foot">
      <button class="btn" type="button" onclick={() => (open = false)}>{t("common.cancel")}</button>
      <button class="btn btn-primary grow">{t("common.save")}</button>
    </div>
  </form>
</Dialog>
