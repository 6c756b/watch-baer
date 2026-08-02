<script lang="ts">
  let { showActions = true }: { showActions?: boolean } = $props();
</script>

<div class="row gap-l wrap detail-head">
  <div class="poster skeleton"></div>
  <div class="stack gap-s grow detail-info">
    <div class="skeleton skeleton-line skeleton-line-title"></div>
    <div class="skeleton skeleton-line skeleton-line-short"></div>
    <div class="skeleton skeleton-line"></div>
    <div class="skeleton skeleton-line skeleton-line-short"></div>
    {#if showActions}
      <div class="skeleton skeleton-line skeleton-line-short"></div>
    {/if}
  </div>
</div>
