<script lang="ts">
  import type { Snippet } from "svelte";
  import { t } from "#lib/i18n/index.svelte.ts";
  import Icon from "./Icon.svelte";

  type Props = { open: boolean; title: string; class: "sheet" | "search"; bar?: Snippet; children: Snippet };
  let { open = $bindable(), title, class: className, bar, children }: Props = $props();
  let dialog = $state<HTMLDialogElement>();

  $effect(() => {
    if (open) dialog?.showModal();
    else dialog?.close();
  });
</script>

<!-- A click on the backdrop lands on the dialog element itself. The keyboard has Escape for that. -->
<dialog
  bind:this={dialog}
  class={className}
  aria-label={title}
  onclose={() => (open = false)}
  onclick={(event) => event.target === dialog && (open = false)}
>
  {#if open}
    <div class="stack">
      <div class="row">
        {#if bar}{@render bar()}{:else}<h2 class="grow">{title}</h2>{/if}
        <button class="icon-btn" type="button" aria-label={t("common.close")} onclick={() => (open = false)}><Icon name="close" /></button>
      </div>
      {@render children()}
    </div>
  {/if}
</dialog>
