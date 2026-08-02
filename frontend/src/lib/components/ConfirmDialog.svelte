<script lang="ts">
  import Modal from "./Modal.svelte";

  let {
    open,
    title,
    message,
    confirmLabel,
    cancelLabel,
    variant = "default",
    onConfirm,
    onCancel,
  }: {
    open: boolean;
    title: string;
    message: string;
    confirmLabel: string;
    cancelLabel: string;
    variant?: "default" | "danger";
    onConfirm: () => void;
    onCancel: () => void;
  } = $props();
</script>

<Modal
  {open}
  onClose={onCancel}
  labelledBy="confirm-dialog-title"
  closeLabel={cancelLabel}
  maxWidth="360px"
  role="alertdialog"
>
  <h2 id="confirm-dialog-title" class="m-0 card-subtitle">{title}</h2>
  <p class="text-muted m-0">{message}</p>
  <div class="row gap-s dialog-actions">
    <button type="button" class="btn btn-secondary" onclick={onCancel}>{cancelLabel}</button>
    <button
      type="button"
      class="btn {variant === 'danger' ? 'btn-danger' : 'btn-primary'}"
      onclick={onConfirm}
    >{confirmLabel}</button>
  </div>
</Modal>

<style>
  .dialog-actions {
    justify-content: flex-end;
  }

  .btn-danger {
    background: var(--danger);
    color: #fff;
  }

  .btn-danger:hover {
    opacity: 0.9;
  }
</style>
