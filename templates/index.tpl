{extends file="layouts/backend.tpl"}

{block name="menu"}
    <details class="ompCrossref__navigation" open>
        <summary>{translate key="common.navigation.site"}</summary>
        {$smarty.block.parent}
    </details>
    {literal}
    <script>
        (() => {
            const compact = window.matchMedia('(max-width: 56rem)');
            const update = () => {
                const navigation = document.querySelector('.ompCrossref__navigation');
                if (navigation) navigation.open = !compact.matches;
            };
            update();
            window.addEventListener('load', update, { once: true });
            compact.addEventListener('change', update);
        })();
    </script>
    {/literal}
{/block}

{block name="page"}
    {capture assign=crossrefUntitled}{translate key="common.untitled"}{/capture}
    <section class="ompCrossref ompCrossref--books">
        <header class="ompCrossref__header">
            <div>
                <h1 class="app__pageHeading">{$pageTitle|escape}</h1>
                <p>{translate key="plugins.importexport.OMPBookDepositCrossref.selectBooks"}</p>
            </div>
            <nav class="ompCrossref__buttons">
            <a class="pkp_button" href="{plugin_url path="history"}">{translate key="plugins.importexport.OMPBookDepositCrossref.trackingHistory"}</a>
            <a class="pkp_button" href="{plugin_url path="settings"}">
                    {translate key="plugins.importexport.OMPBookDepositCrossref.configTab"}
                </a>
            </nav>
    </header>

        <form id="ompCrossrefBatchForm" action="{plugin_url path="exportSubmissionsBounce"}" method="post">
            {csrf}
            <input type="hidden" name="depositEnvironment" value="{$savedEnvironment|escape}">
            <input v-for="id in selectedSubmissions" :key="id" type="hidden" name="selectedSubmissions[]" :value="id">
        </form>

        <submissions-list-panel v-bind="components.submissions" @set="set">
            <template v-slot:item="{ldelim}item{rdelim}">
                <div class="listPanel__itemSummary ompCrossref__row">
                    <label class="ompCrossref__book">
                        <input type="checkbox" :value="item.id" v-model="selectedSubmissions"
                            :disabled="selectedSubmissions.length >= {$maxBooks} && !selectedSubmissions.includes(item.id)">
                        <span class="listPanel__itemSubTitle">
                            <span class="ompCrossref__bookId">{{ item.id }}</span>
                            <span aria-hidden="true"> – </span>
                            {{ Object.values((item.publications?.find(publication => publication.id === item.currentPublicationId) ?? item.publications?.[0])?.title ?? {}).find(Boolean) || '{$crossrefUntitled|escape:'javascript'|escape:'html'}' }}
                        </span>
                    </label>
                    <a class="pkp_button ompCrossref__view"
                        :href="item.urlEditorialWorkflow || item.urlWorkflow || item.urlPublished || '{$catalogBookUrl|escape:'javascript'|escape:'html'}'.replace('__crossref_book_id__', item.id)">
                        {translate key="common.view"}
                    </a>
                </div>
            </template>
        </submissions-list-panel>

        <section class="ompCrossref__actions">
            <div class="ompCrossref__selection">
                <span role="status">
                    <strong>{{ selectedSubmissions.length }}</strong>
                    {translate key="plugins.importexport.OMPBookDepositCrossref.selectedCount"}
                </span>
                <button type="button" class="pkp_button" v-if="selectedSubmissions.length" @click="selectedSubmissions = []">
                    {translate key="plugins.importexport.OMPBookDepositCrossref.clearSelection"}
                </button>
            </div>
            <div class="ompCrossref__buttons">
                <button class="pkp_button" type="submit" form="ompCrossrefBatchForm" :disabled="!selectedSubmissions.length">
                    {translate key="plugins.importexport.OMPBookDepositCrossref.exportButton"}
                </button>
                {if $passwordConfigured && $savedLoginId}
                    <button class="pkp_button pkp_button_primary" type="submit" form="ompCrossrefBatchForm"
                        formaction="{plugin_url path="depositSubmissionsBounce"}"
                        :disabled="!selectedSubmissions.length">
                        {if $savedEnvironment === 'live'}
                            {translate key="plugins.importexport.OMPBookDepositCrossref.depositLive"}
                        {else}
                            {translate key="plugins.importexport.OMPBookDepositCrossref.depositTest"}
                        {/if}
                    </button>
                {/if}
            </div>
            <p class="ompCrossref__batchLimit">{translate key="plugins.importexport.OMPBookDepositCrossref.batchLimit" limit=$maxBooks}</p>
            {if !$passwordConfigured || !$savedLoginId}
                <p class="ompCrossref__note">{translate key="plugins.importexport.OMPBookDepositCrossref.depositNoConfig"}</p>
            {elseif $savedEnvironment === 'live'}
                <label class="ompCrossref__note ompCrossref__note--live">
                    <input type="checkbox" name="confirmLive" value="1" form="ompCrossrefBatchForm">
                    {translate key="plugins.importexport.OMPBookDepositCrossref.confirmLive"}
                </label>
            {/if}
        </section>
    </section>
{/block}
