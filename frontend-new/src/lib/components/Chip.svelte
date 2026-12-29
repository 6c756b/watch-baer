<script lang="ts">
  import Icon from "./Icon.svelte";

  let { on, label, set }: { on: boolean; label: string; set: (on: boolean) => void } = $props();
</script>

<!-- The label stays the same in both states, so nothing moves when it is clicked. -->
<button class="chip" type="button" aria-pressed={on} onclick={() => set(!on)}>
  <span><Icon name={on ? "check" : "plus"} />{label}</span>
</button>
