{extends file="layouts/backend.tpl"}

{block name="page"}
    <section class="ompCrossref ompCrossref--narrow">
        <header class="ompCrossref__header">
            <h1 class="app__pageHeading">{translate key="plugins.importexport.OMPBookDepositCrossref.depositResultTitle"}</h1>
            <a class="pkp_button" href="{plugin_url path="index"}">{translate key="plugins.importexport.OMPBookDepositCrossref.backToBooks"}</a>
        </header>
        <div class="ompCrossref__settings">
            <p role="status">{$result.message|escape}</p>
            {if !empty($result.batchId)}
                <dl class="ompCrossref__details">
                    <dt>{translate key="plugins.importexport.OMPBookDepositCrossref.batchId"}</dt>
                    <dd><code>{$result.batchId|escape}</code></dd>
                    <dt>{translate key="plugins.importexport.OMPBookDepositCrossref.depositResultEnvironment"}</dt>
                    <dd>{$result.environment|escape}</dd>
                    {if $result.status}
                        <dt>HTTP</dt>
                        <dd>{$result.status|escape}</dd>
                    {/if}
                    {if $result.submissionId}
                        <dt>{translate key="plugins.importexport.OMPBookDepositCrossref.submissionId"}</dt>
                        <dd>{$result.submissionId|escape}</dd>
                    {/if}
                </dl>
            {/if}
        </div>
    </section>
{/block}
