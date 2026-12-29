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

    <nav class="ompCrossref__trackingTabs" aria-label="{translate key="plugins.importexport.OMPBookDepositCrossref.trackingHistory"}">
        <a href="{plugin_url path="history"}"{if $isHistory} aria-current="page"{/if}>{translate key="plugins.importexport.OMPBookDepositCrossref.historyTab"}</a>
        <a href="{plugin_url path="lookupBatch"}"{if !$isHistory} aria-current="page"{/if}>{translate key="plugins.importexport.OMPBookDepositCrossref.lookupTab"}</a>
    </nav>

    {if $isHistory}
        {if $clearRejected}
            <p class="ompCrossref__note" role="alert">{translate key="plugins.importexport.OMPBookDepositCrossref.clearHistoryRejected"}</p>
        {elseif $historyCleared}
            <p class="ompCrossref__note" role="status">{translate key="plugins.importexport.OMPBookDepositCrossref.historyCleared"}</p>
        {/if}

        {if $items}
            {if $confirmClear}
                <form class="ompCrossref__settings ompCrossref--narrow ompCrossref__clearHistory" action="{plugin_url path="clearHistory"}" method="post">
                    {csrf}
                    <h2>{translate key="plugins.importexport.OMPBookDepositCrossref.clearHistoryConfirmTitle"}</h2>
                    <p>{translate key="plugins.importexport.OMPBookDepositCrossref.clearHistoryConfirmText"}</p>
                    <div class="ompCrossref__buttons">
                        <button type="submit" class="pkp_button ompCrossref__dangerButton">{translate key="plugins.importexport.OMPBookDepositCrossref.clearHistory"}</button>
                        <a class="pkp_button" href="{plugin_url path="history"}">{translate key="common.cancel"}</a>
                    </div>
                </form>
            {else}
                <div class="ompCrossref__clearHistory">
                    <a class="pkp_button" href="{url page="management" op="importexport" path=["plugin", $trackingPluginName, "history"] historyPage=$page confirmClear=1}">{translate key="plugins.importexport.OMPBookDepositCrossref.clearHistory"}</a>
                </div>
            {/if}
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
    {else}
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
            {if $canApproveExternalBatch}
                <label class="ompCrossref__removeSecret">
                    <input type="checkbox" name="confirmBatchOwnership" value="1">
                    {translate key="plugins.importexport.OMPBookDepositCrossref.confirmBatchOwnership"}
                </label>
            {else}
                <p>{translate key="plugins.importexport.OMPBookDepositCrossref.lookupOwnedBatches"}</p>
            {/if}
            <div><button type="submit" class="pkp_button">{translate key="plugins.importexport.OMPBookDepositCrossref.trackExistingButton"}</button></div>
        </form>
    {/if}
</section>
{/block}
