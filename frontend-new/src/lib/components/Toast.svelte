<script lang="ts">
  import { t } from "#lib/i18n/index.svelte.ts";
  import { hideToast, holdToast, resumeToast, toast } from "#lib/toast.svelte.ts";

  let box = $state<HTMLElement>();

  $effect(() => {
    // A new message can appear where pointer or focus already are, then there is no event for it.
    if (toast.current && box?.matches(":hover, :focus-within")) holdToast();
  });

  function leave() {
    if (!box?.matches(":hover, :focus-within")) resumeToast();
  }

  function undo() {
    const action = toast.current?.undo;
    hideToast();
    action?.();
  }
</script>

<div role="status">
  {#if toast.current}
    <!-- Not a control: it only waits as long as somebody is reading it. -->
    <!-- svelte-ignore a11y_no_static_element_interactions -->
    <div
      bind:this={box}
      class="toast"
      onpointerenter={holdToast}
      onpointerleave={leave}
      onfocusin={holdToast}
      onfocusout={() => setTimeout(leave)}
    >
      <span class="grow">{toast.current.message}</span>
      {#if toast.current.undo}<button class="link" type="button" onclick={undo}>{t("watched.undo")}</button>{/if}
    </div>
  {/if}
</div>
