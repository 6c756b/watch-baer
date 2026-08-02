<script lang="ts">
  import { saveNote, type NoteItemType } from "../api/notes";
  import { apiErrorMessage } from "../api/errors";
  import { toasts } from "../stores/toast";
  import { t } from "../i18n";
  import Modal from "./Modal.svelte";

  let {
    open,
    itemType,
    id,
    note = $bindable(),
    onClose,
  }: {
    open: boolean;
    itemType: NoteItemType;
    id: number;
    note: string | null;
    onClose: () => void;
  } = $props();

  let draft = $state(note ?? "");
  let saving = $state(false);

  // Re-seed the draft from the current note every time the modal opens, so a cancelled
  // edit from a previous open doesn't leak into the next one.
  $effect(() => {
    if (open) {
      draft = note ?? "";
    }
  });

  async function handleSave() {
    saving = true;
    try {
      await saveNote(itemType, id, draft);
      note = draft.trim() || null;
      onClose();
    } catch (e) {
      toasts.push(apiErrorMessage(e, "notes.saveError", $t), "error");
    } finally {
      saving = false;
    }
  }
</script>

<Modal {open} {onClose} labelledBy="note-modal-title" closeLabel={$t("common.cancel")}>
  <h2 id="note-modal-title" class="m-0 card-subtitle">{$t("notes.label")}</h2>
  <textarea
    class="input note-textarea"
    placeholder={$t("notes.placeholder")}
    maxlength="1000"
    bind:value={draft}
  ></textarea>
  <div class="row gap-s dialog-actions">
    <button type="button" class="btn btn-secondary" onclick={onClose}>{$t("common.cancel")}</button>
    <button type="button" class="btn btn-primary" disabled={saving} onclick={handleSave}>{$t("notes.save")}</button>
  </div>
</Modal>

<style>
  .dialog-actions {
    justify-content: flex-end;
  }

  .note-textarea {
    min-height: 120px;
    resize: vertical;
    font: inherit;
  }
</style>
