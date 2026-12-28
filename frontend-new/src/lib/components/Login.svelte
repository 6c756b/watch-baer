<script lang="ts">
  import { asset } from "$app/paths";
  import { login } from "#lib/api/queries.ts";
  import { errorText, t } from "#lib/i18n/index.svelte.ts";
  import { expired } from "#lib/session.svelte.ts";
  import PageTitle from "./PageTitle.svelte";

  let password = $state("");
  let error = $state("");
  let pending = $state(false);

  async function submit(event: SubmitEvent) {
    event.preventDefault();
    pending = true;
    error = "";
    try {
      await login(password);
    } catch (reason) {
      error = errorText(reason);
    } finally {
      pending = false;
    }
  }
</script>

<PageTitle parts={[t("login.submit")]} />

<main class="notice">
  <img class="mascot" src={asset("logo.webp")} alt="" />
  <h1><img class="wordmark" src={asset("logo-wordmark.webp")} alt="[watch]Bär" /></h1>
  <form class="stack" onsubmit={submit}>
    <!-- There is only one user, but password managers want a name to store the password under. -->
    <input name="username" autocomplete="username" value="watchbaer" hidden />
    <label class="field">
      <input
        type="password"
        bind:value={password}
        placeholder={t("login.password")}
        aria-label={t("login.password")}
        autocomplete="current-password"
        required
      />
    </label>
    <button class="btn btn-primary" disabled={pending}>{t("login.submit")}</button>
    <p role="alert">{error || (expired.changeLost ? t("login.changeLost") : "")}</p>
  </form>
</main>
