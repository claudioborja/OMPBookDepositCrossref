{extends file="layouts/backend.tpl"}

{block name="page"}
<section class="ompCrossref">
    <header class="ompCrossref__header">
        <div>
            <h1 class="app__pageHeading">{translate key="plugins.importexport.OMPBookDepositCrossref.trackingHistory"}</h1>
            <p>{translate key="plugins.importexport.OMPBookDepositCrossref.trackingOverview"}</p>
        </div>
        <a class="pkp_button" href="{plugin_url path="index"}">{translate key="plugins.importexport.OMPBookDepositCrossref.backToBooks"}</a>
    </header>

    {if $items}
        <div class="ompCrossref__trackingList">
            <table>
                <thead>
                    <tr>
                        <th scope="col">{translate key="plugins.importexport.OMPBookDepositCrossref.trackingFilename"}</th>
                        <th scope="col">{translate key="plugins.importexport.OMPBookDepositCrossref.depositResultEnvironment"}</th>
                        <th scope="col">{translate key="plugins.importexport.OMPBookDepositCrossref.trackingStatus"}</th>
                        <th scope="col">{translate key="plugins.importexport.OMPBookDepositCrossref.trackingCreated"}</th>
                    </tr>
                </thead>
                <tbody>
                    {foreach from=$items item=batch}
                        <tr>
                            <th scope="row"><a href="{url page="management" op="importexport" path=["plugin", $trackingPluginName, "batch"] batchId=$batch.batch_id trackingEnvironment=$batch.environment}">{$batch.filename|escape}</a></th>
                            <td>{$batch.environment|escape}</td>
                            <td>{translate key=$batch.trackingStateKey}</td>
                            <td><time>{$batch.created_at|escape}</time></td>
                        </tr>
                    {/foreach}
                </tbody>
            </table>
        </div>
        {if $lastPage > 1}
            <nav class="ompCrossref__buttons" aria-label="{translate key="plugins.importexport.OMPBookDepositCrossref.trackingHistory"}">
                {if $page > 1}
                    <a class="pkp_button" href="{url page="management" op="importexport" path=["plugin", $trackingPluginName, "history"] historyPage=$page-1}">{translate key="navigation.previousPage"}</a>
                {/if}
                <span>{translate key="plugins.importexport.OMPBookDepositCrossref.trackingPage" page=$page lastPage=$lastPage}</span>
                {if $page < $lastPage}
                    <a class="pkp_button" href="{url page="management" op="importexport" path=["plugin", $trackingPluginName, "history"] historyPage=$page+1}">{translate key="navigation.nextPage"}</a>
                {/if}
            </nav>
        {/if}
    {else}
        <p class="ompCrossref__note">{translate key="plugins.importexport.OMPBookDepositCrossref.trackingEmpty"}</p>
    {/if}

    <form class="ompCrossref__settings ompCrossref--narrow ompCrossref__trackForm" action="{plugin_url path="trackExisting"}" method="post">
        {csrf}
        <h2>{translate key="plugins.importexport.OMPBookDepositCrossref.trackExistingTitle"}</h2>
        <label>
            <strong>{translate key="plugins.importexport.OMPBookDepositCrossref.trackingFilename"}</strong>
            <input required type="text" name="batchId" maxlength="104" aria-describedby="trackExistingHelp">
            <small id="trackExistingHelp">{translate key="plugins.importexport.OMPBookDepositCrossref.trackExistingHelp"}</small>
        </label>
        <label>
            <strong>{translate key="plugins.importexport.OMPBookDepositCrossref.depositEnvironment"}</strong>
            <select name="trackEnvironment">
                <option value="test"{if $savedEnvironment === 'test'} selected{/if}>{translate key="plugins.importexport.OMPBookDepositCrossref.depositEnvironmentTest"}</option>
                <option value="live"{if $savedEnvironment === 'live'} selected{/if}>{translate key="plugins.importexport.OMPBookDepositCrossref.depositEnvironmentLive"}</option>
            </select>
        </label>
        <div><button type="submit" class="pkp_button">{translate key="plugins.importexport.OMPBookDepositCrossref.trackExistingButton"}</button></div>
    </form>
</section>
{/block}
