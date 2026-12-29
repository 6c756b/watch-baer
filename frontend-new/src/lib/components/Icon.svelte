<script lang="ts" module>
  const paths = {
    check: "M4 12.5l5.5 5.5L20 6.5",
    close: "M5 5l14 14M19 5L5 19",
    chevron: "M5 9l7 7 7-7",
    back: "M15 5l-7 7 7 7",
    up: "M5 15l7-7 7 7",
    plus: "M12 5v14M5 12h14",
    search: "M17 10.5a6.5 6.5 0 1 1-13 0a6.5 6.5 0 0 1 13 0zM15.5 15.5L21 21",
    filter:
      "M4 7h9.5M18.5 7H20M4 17h1.5M10.5 17H20M18.5 7a2.5 2.5 0 1 1-5 0a2.5 2.5 0 0 1 5 0zM10.5 17a2.5 2.5 0 1 1-5 0a2.5 2.5 0 0 1 5 0z",
    settings:
      "M4 12h9.5M18.5 12H20M4 5.5h1.5M10.5 5.5H20M4 18.5h3M12 18.5h8M18.5 12a2.5 2.5 0 1 1-5 0a2.5 2.5 0 0 1 5 0zM10.5 5.5a2.5 2.5 0 1 1-5 0a2.5 2.5 0 0 1 5 0zM12 18.5a2.5 2.5 0 1 1-5 0a2.5 2.5 0 0 1 5 0z",
    edit: "M5 19l1-4L16.5 4.5l3 3L9 18z",
    star: "M12 3.5l2.6 5.4 5.9.8-4.3 4.1 1 5.9-5.2-2.8-5.2 2.8 1-5.9-4.3-4.1 5.9-.8z",
    watching: "M6 4l14 8-14 8z",
    library: "M4 5h16M4 12h16M4 19h10",
    discover: "M20.5 12a8.5 8.5 0 1 1-17 0a8.5 8.5 0 0 1 17 0zM15.5 8.5l-2 5-5 2 2-5z",
  };
  export type IconName = keyof typeof paths;
</script>

<script lang="ts">
  let { name }: { name: IconName } = $props();
</script>

<svg viewBox="0 0 24 24" aria-hidden="true"><path d={paths[name]} /></svg>
