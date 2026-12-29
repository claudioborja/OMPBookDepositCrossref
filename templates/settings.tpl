{extends file="layouts/backend.tpl"}

{block name="page"}
    <section class="ompCrossref ompCrossref--narrow">
        <header class="ompCrossref__header">
            <div>
                <h1 class="app__pageHeading">{translate key="plugins.importexport.OMPBookDepositCrossref.configTab"}</h1>
                <p>{translate key="plugins.importexport.OMPBookDepositCrossref.configOverview"}</p>
            </div>
            <a class="pkp_button" href="{plugin_url path="index"}">
                {translate key="plugins.importexport.OMPBookDepositCrossref.backToBooks"}
            </a>
        </header>
        {if $settingsError}
            <p class="ompCrossref__note ompCrossref__note--live" role="alert">{$settingsError|escape}</p>
        {elseif $settingsSaved}
            <p class="ompCrossref__note" role="status">{translate key="plugins.importexport.OMPBookDepositCrossref.configSaved"}</p>
        {/if}
        <form action="{plugin_url path="saveSettingsBounce"}" method="post" class="ompCrossref__settings">
            {csrf}
            <label>
                <strong>{translate key="plugins.importexport.OMPBookDepositCrossref.depositEnvironment"}</strong>
                <select name="crossrefEnvironment">
                    <option value="test"{if $savedEnvironment === 'test'} selected{/if}>{translate key="plugins.importexport.OMPBookDepositCrossref.depositEnvironmentTest"}</option>
                    <option value="live"{if $savedEnvironment === 'live'} selected{/if}>{translate key="plugins.importexport.OMPBookDepositCrossref.depositEnvironmentLive"}</option>
                </select>
            </label>
            <label>
                <strong>{translate key="plugins.importexport.OMPBookDepositCrossref.depositLoginId"}</strong>
                <input type="text" name="crossrefLoginId" maxlength="255" autocomplete="off" value="{$savedLoginId|escape}" aria-describedby="crossrefLoginHelp">
                <small id="crossrefLoginHelp">{translate key="plugins.importexport.OMPBookDepositCrossref.loginIdHint"}</small>
            </label>
            <label>
                <strong>{translate key="plugins.importexport.OMPBookDepositCrossref.passwordLabel"}</strong>
                <input type="password" name="crossrefPassword" maxlength="1024" autocomplete="new-password" aria-describedby="crossrefPasswordHelp">
                <small id="crossrefPasswordHelp">{translate key="plugins.importexport.OMPBookDepositCrossref.passwordHelp"}</small>
            </label>
            <label class="ompCrossref__removeSecret">
                <input type="checkbox" name="removeCrossrefPassword" value="1">
                {translate key="plugins.importexport.OMPBookDepositCrossref.removePassword"}
            </label>
            <p class="ompCrossref__note">
                {if $passwordConfigured}
                    {translate key="plugins.importexport.OMPBookDepositCrossref.secretFound" environment=$savedEnvironment}
                {else}
                    {translate key="plugins.importexport.OMPBookDepositCrossref.secretMissing" environment=$savedEnvironment}
                {/if}
            </p>
            <div>
                <button class="pkp_button pkp_button_primary" type="submit">
                    {translate key="plugins.importexport.OMPBookDepositCrossref.configSaveButton"}
                </button>
            </div>
        </form>
    </section>
{/block}
