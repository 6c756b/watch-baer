<script lang="ts">
  import type { Snippet } from "svelte";

  let {
    open,
    onClose,
    labelledBy,
    closeLabel,
    maxWidth = "420px",
    role = "dialog",
    children,
  }: {
    open: boolean;
    onClose: () => void;
    labelledBy: string;
    closeLabel: string;
    maxWidth?: string;
    role?: "dialog" | "alertdialog";
    children: Snippet;
  } = $props();

  function handleWindowKeydown(e: KeyboardEvent) {
    if (open && e.key === "Escape") {
      onClose();
    }
  }
</script>

<svelte:window onkeydown={handleWindowKeydown} />

{#if open}
  <div class="dialog-backdrop">
    <button
      type="button"
      class="dialog-backdrop-close"
      onclick={onClose}
      aria-label={closeLabel}
    ></button>
    <div
      class="card stack gap-m dialog"
      {role}
      aria-modal="true"
      aria-labelledby={labelledBy}
      tabindex="-1"
      style="max-width: {maxWidth}"
    >
      {@render children()}
    </div>
  </div>
{/if}

<style>
  .dialog-backdrop {
    position: fixed;
    inset: 0;
    background: rgba(0, 0, 0, 0.5);
    display: flex;
    align-items: center;
    justify-content: center;
    z-index: 100;
    padding: var(--space-l);
  }

  .dialog-backdrop-close {
    position: absolute;
    inset: 0;
    width: 100%;
    height: 100%;
    border: none;
    background: none;
    padding: 0;
    cursor: default;
  }

  .dialog {
    position: relative;
    width: 100%;
  }
</style>
