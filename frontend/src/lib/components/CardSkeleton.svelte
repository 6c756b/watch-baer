<div class="card stack gap-s">
  <div class="poster skeleton"></div>
  <div class="skeleton skeleton-line"></div>
  <div class="skeleton skeleton-line skeleton-line-short"></div>
</div>

<style>
  /* The global .poster rule is sized for the fixed-width detail-page header -- grid cards
     (LibraryCard/ShowCard/SearchResultCard) all override it to size with the column instead,
     otherwise the fixed 220px poster overflows a narrower grid cell. */
  .poster {
    width: auto;
  }
</style>
