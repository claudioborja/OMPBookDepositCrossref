{extends file="layouts/backend.tpl"}

{block name="page"}
    <section class="ompCrossref">
        <header class="ompCrossref__header">
            <div>
                <h1 class="app__pageHeading">{$pageTitle|escape}</h1>
                <p>{translate key="plugins.importexport.OMPBookDepositCrossref.selectBooks"}</p>
            </div>
            <a class="pkp_button" href="{plugin_url path="settings"}">
                {translate key="plugins.importexport.OMPBookDepositCrossref.configTab"}
            </a>
        </header>

        <form id="ompCrossrefBatchForm" action="{plugin_url path="exportSubmissionsBounce"}" method="post">
            {csrf}
            <input type="hidden" name="depositEnvironment" value="{$savedEnvironment|escape}">
            <input v-for="id in selectedSubmissions" :key="id" type="hidden" name="selectedSubmissions[]" :value="id">
        </form>

        <submissions-list-panel v-bind="components.submissions" @set="set">
            <template v-slot:item="{ldelim}item{rdelim}">
                <div class="ompCrossref__row">
                    <label class="ompCrossref__book">
                        <input type="checkbox" :value="item.id" v-model="selectedSubmissions"
                            :disabled="selectedSubmissions.length >= {$maxBooks} && !selectedSubmissions.includes(item.id)">
                        <span>
                            <strong>{{ Object.values((item.publications?.find(publication => publication.id === item.currentPublicationId) ?? item.publications?.[0])?.title ?? {}).find(Boolean) || __('common.untitled') }}</strong>
                            <small>#{{ item.id }}</small>
                        </span>
                    </label>
                    <pkp-button v-if="item.urlEditorialWorkflow || item.urlWorkflow || item.urlPublished" element="a" :href="item.urlEditorialWorkflow || item.urlWorkflow || item.urlPublished">
                        {{ __('common.view') }}
                    </pkp-button>
                </div>
            </template>
        </submissions-list-panel>

        <section class="ompCrossref__actions">
            <div class="ompCrossref__selection">
                <span role="status">
                    <strong>{{ selectedSubmissions.length }}</strong> / {$maxBooks}
                    {translate key="plugins.importexport.OMPBookDepositCrossref.selectedCount"}
                </span>
                <button type="button" class="pkp_button" :disabled="!selectedSubmissions.length" @click="selectedSubmissions = []">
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
