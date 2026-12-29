{extends file="layouts/backend.tpl"}

{block name="page"}
<section class="ompCrossref ompCrossref--narrow">
    <header class="ompCrossref__header">
        <h1 class="app__pageHeading">{translate key="plugins.importexport.OMPBookDepositCrossref.depositResultTitle"}</h1>
        <a class="pkp_button" href="{plugin_url path="history"}">{translate key="plugins.importexport.OMPBookDepositCrossref.trackingHistory"}</a>
    </header>
    <section class="ompCrossref__settings">
        <p role="status" class="ompCrossref__note">{translate key=$batch.trackingStateKey}</p>
        <dl class="ompCrossref__details">
            <dt>{translate key="plugins.importexport.OMPBookDepositCrossref.batchId"}</dt>
            <dd><code>{$batch.batch_id|escape}</code></dd>
            <dt>{translate key="plugins.importexport.OMPBookDepositCrossref.trackingFilename"}</dt>
            <dd>{$batch.filename|escape}</dd>
            <dt>{translate key="plugins.importexport.OMPBookDepositCrossref.depositResultEnvironment"}</dt>
            <dd>{$batch.environment|escape}</dd>
            {if $batch.submission_id}
                <dt>{translate key="plugins.importexport.OMPBookDepositCrossref.submissionId"}</dt>
                <dd>{$batch.submission_id|escape}</dd>
            {/if}
            {if $batch.submission_http}
                <dt>{translate key="plugins.importexport.OMPBookDepositCrossref.trackingSubmissionHttp"}</dt>
                <dd>{$batch.submission_http|escape}</dd>
            {/if}
            {if $batch.checked_at}
                <dt>{translate key="plugins.importexport.OMPBookDepositCrossref.trackingChecked"}</dt>
                <dd>{$batch.checked_at|escape}</dd>
            {/if}
            {if $batch.lookup_http && $batch.lookup_http >= 400}
                <dt>{translate key="plugins.importexport.OMPBookDepositCrossref.trackingLookupHttp"}</dt>
                <dd>{$batch.lookup_http|escape}</dd>
            {/if}
            {if $batch.state === 'completed'}
                <dt>{translate key="plugins.importexport.OMPBookDepositCrossref.trackingTotals"}</dt>
                <dd>{translate key="plugins.importexport.OMPBookDepositCrossref.trackingCounts" total=$batch.record_count success=$batch.success_count warnings=$batch.warning_count failed=$batch.failure_count}</dd>
            {/if}
        </dl>
        {if $checkDeferred}
            <p role="status">{translate key="plugins.importexport.OMPBookDepositCrossref.checkDeferred"}</p>
        {/if}
        {if $canRefresh}
            <form action="{plugin_url path="refreshBatch"}" method="post">
                {csrf}
                <input type="hidden" name="batchId" value="{$batch.batch_id|escape}">
                <input type="hidden" name="trackingEnvironment" value="{$batch.environment|escape}">
                <button type="submit" class="pkp_button">{translate key="plugins.importexport.OMPBookDepositCrossref.trackingRefresh"}</button>
            </form>
        {/if}
    </section>
    {if $diagnostics}
        <h2>{translate key="plugins.importexport.OMPBookDepositCrossref.trackingDiagnostics"}</h2>
        <ul class="ompCrossref__diagnostics">
            {foreach from=$diagnostics item=record}
                <li>
                    <strong>{$record.status|escape}</strong>
                    {if $record.doi}<code>{$record.doi|escape}</code>{/if}
                    <p>{$record.message|escape}</p>
                </li>
            {/foreach}
        </ul>
    {/if}
</section>
{/block}
