<script lang="ts">
  let { variant, text, icon }: { variant: "loading" | "empty" | "error"; text: string; icon?: string } = $props();
</script>

<div class="state-message state-message-{variant}">
  {#if variant === "loading"}
    <img class="state-icon-loading" src="{import.meta.env.BASE_URL}loading-raccoon.png" alt="" />
  {:else if variant === "empty"}
    <img class="state-icon-empty" src="{import.meta.env.BASE_URL}{icon ?? 'empty-raccoon.png'}" alt="" />
  {:else}
    <svg class="state-icon" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.5" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
      <circle cx="12" cy="12" r="9" />
      <line x1="12" y1="8" x2="12" y2="13" />
      <circle cx="12" cy="16.5" r="0.9" fill="currentColor" stroke="none" />
    </svg>
  {/if}
  <p>{text}</p>
</div>

<style>
  .state-message {
    display: flex;
    flex-direction: column;
    align-items: center;
    gap: var(--space-s);
    padding: var(--space-xl) var(--space-m);
    text-align: center;
  }

  .state-message p {
    color: var(--text-muted);
  }

  .state-message-error p {
    color: var(--danger);
  }

  .state-icon {
    width: 32px;
    height: 32px;
    color: var(--text-muted);
  }

  .state-message-error .state-icon {
    color: var(--danger);
  }

  .state-icon-loading {
    width: 280px;
    height: auto;
    transform-origin: bottom center;
    animation: raccoon-wobble 1s ease-in-out infinite;
  }

  .state-icon-empty {
    width: 220px;
    height: auto;
  }

  @keyframes raccoon-wobble {
    0%, 100% {
      transform: rotate(-5deg);
    }
    50% {
      transform: rotate(5deg);
    }
  }
</style>
