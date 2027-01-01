<template>
	<div class="wn-shell">
		<!-- TOP SOURCE CONTEXT STRIP -->
		<header class="wn-topbar">
			<div class="wn-topbar-left">
				<div class="wn-brand-pill">
					<CdxIcon :icon="icons.cdxIconArticles" size="small"></CdxIcon>
					<span>Studio Sources</span>
					<strong class="wn-brand-count">{{ activeSourceCount }}</strong>
				</div>

				<div
					class="wn-chip-strip"
					role="list"
					aria-label="Selected wiki sources">
					<span
						v-for="title in selectedPages"
						:key="title"
						role="listitem"
						class="wn-chip"
					>
						<span class="wn-chip-label">{{ title }}</span>
						<button
							type="button"
							class="wn-chip-remove"
							:aria-label="'Remove ' + title"
							@click="togglePage( title )"
						>
							<CdxIcon :icon="icons.cdxIconClose" size="x-small"></CdxIcon>
						</button>
					</span>

					<span
						v-if="category.trim()"
						role="listitem"
						class="wn-chip wn-chip-category">
						<span class="wn-chip-label">Category: {{ category.trim() }}</span>
						<button
							type="button"
							class="wn-chip-remove"
							aria-label="Remove category filter"
							@click="category = ''"
						>
							<CdxIcon :icon="icons.cdxIconClose" size="x-small"></CdxIcon>
						</button>
					</span>

					<span v-if="!hasSources" class="wn-empty-sources-hint">
						No sources selected yet — add wiki pages to begin.
					</span>
				</div>
			</div>

			<div class="wn-topbar-actions">
				<CdxButton
					weight="normal"
					action="default"
					@click="sourcesDialogOpen = true"
				>
					<CdxIcon :icon="icons.cdxIconAdd"></CdxIcon>
					Manage Sources
				</CdxButton>
			</div>
		</header>

		<!-- MAIN 2-COLUMN WORKSPACE: RESEARCH DIALOGUE (LEFT) + SYNTHESIS STUDIO (RIGHT) -->
		<div class="wn-grid">
			<!-- LEFT COLUMN: RESEARCH DIALOGUE -->
			<main class="wn-card wn-dialogue">
				<div class="wn-card-head">
					<div class="wn-card-title-group">
						<h2 class="wn-card-title">
							Research Dialogue
						</h2>
						<span class="wn-card-sub">Grounded strictly in your {{ activeSourceCount }} selected source(s)</span>
					</div>
					<CdxButton
						v-if="chatMessages.length"
						weight="quiet"
						action="destructive"
						aria-label="Clear dialogue"
						@click="chatMessages = []"
					>
						<CdxIcon :icon="icons.cdxIconTrash"></CdxIcon>
						Clear
					</CdxButton>
				</div>

				<div class="wn-dialogue-feed">
					<div v-if="!chatMessages.length && !chatLoading" class="wn-welcome">
						<div class="wn-welcome-kicker">
							Source-Grounded Q&amp;A
						</div>
						<h3 class="wn-welcome-heading">
							Interrogate your selected wiki pages
						</h3>
						<p class="wn-muted">
							Ask comparisons, timelines, or fact checks. Every answer renders cleanly with inline clickable wiki citations.
						</p>
						<div class="wn-prompt-list">
							<button
								v-for="prompt in starterPrompts"
								:key="prompt"
								type="button"
								class="wn-prompt-btn"
								:disabled="!hasSources"
								@click="askStarter( prompt )"
							>
								<span>{{ prompt }}</span>
								<span class="wn-prompt-arrow" aria-hidden="true">→</span>
							</button>
						</div>
					</div>

					<article
						v-for="( msg, idx ) in chatMessages"
						:key="idx"
						class="wn-entry"
						:class="msg.role === 'user' ? 'wn-entry-user' : 'wn-entry-assistant'"
					>
						<div class="wn-entry-top">
							<span class="wn-entry-role">
								{{ msg.role === 'user' ? 'Question' : 'Grounded Answer' }}
							</span>
							<CdxButton
								v-if="msg.role === 'bot'"
								weight="quiet"
								aria-label="Copy answer"
								@click="copyPlain( msg.text, 'msg_' + idx )"
							>
								<CdxIcon :icon="copiedId === 'msg_' + idx ? icons.cdxIconCheck : icons.cdxIconCopy" size="small"></CdxIcon>
							</CdxButton>
						</div>

						<!-- User question stays clean plain text; Assistant answer renders rich formatted HTML -->
						<div v-if="msg.role === 'user'" class="wn-entry-question">
							{{ msg.text }}
						</div>
						<!-- eslint-disable-next-line vue/no-v-html -->
						<div
							v-else
							class="wn-rich"
							v-html="renderRich( msg.text, msg.sources )"></div>

						<div v-if="msg.sources && msg.sources.length" class="wn-citations">
							<span class="wn-cite-label">{{ citationInfo( msg ).label }}</span>
							<a
								v-for="src in citationInfo( msg ).items"
								:key="src.title"
								:href="src.href"
								:title="src.excerpt || src.title"
								target="_blank"
								rel="noopener noreferrer"
								class="wn-citation-chip"
							>
								<CdxIcon :icon="icons.cdxIconReference" size="x-small"></CdxIcon>
								{{ src.title }}
							</a>
						</div>
					</article>

					<div v-if="chatLoading" class="wn-loading-box">
						<p class="wn-muted">
							Synthesizing answer from selected pages…
						</p>
						<CdxProgressBar inline></CdxProgressBar>
					</div>
				</div>

				<div class="wn-composer">
					<label class="wn-sr-only" for="wn-question-input">Ask Wanda Studio</label>
					<CdxTextInput
						id="wn-question-input"
						v-model="question"
						placeholder="Ask a question across your selected sources…"
						class="wn-composer-input"
						@keyup.enter="sendChat"
					></CdxTextInput>
					<CdxButton
						action="progressive"
						weight="primary"
						:disabled="chatLoading || !hasSources || !question.trim()"
						@click="sendChat"
					>
						Ask
					</CdxButton>
				</div>
			</main>

			<!-- RIGHT COLUMN: SYNTHESIS STUDIO -->
			<section class="wn-card wn-studio">
				<div class="wn-card-head">
					<div class="wn-card-title-group">
						<h2 class="wn-card-title">
							Synthesis Studio
						</h2>
						<span class="wn-card-sub">Interactive Codex views for audio, briefings, FAQs, timelines &amp; mind maps</span>
					</div>
				</div>

				<!-- Clean Mode Picker Strip -->
				<div
					class="wn-mode-strip"
					role="tablist"
					aria-label="Studio output formats">
					<button
						v-for="item in studioModes"
						:key="item.id"
						type="button"
						role="tab"
						:aria-selected="selectedStudioMode === item.id"
						class="wn-mode-pill"
						:class="{ 'wn-mode-pill-active': selectedStudioMode === item.id }"
						@click="selectedStudioMode = item.id"
					>
						<CdxIcon :icon="item.icon" size="small"></CdxIcon>
						<span>{{ item.label }}</span>
					</button>
				</div>

				<!-- Context-Sensitive Generation Bar -->
				<div class="wn-studio-controls">
					<div
						v-if="selectedStudioMode === 'audio'"
						class="wn-audio-mode-row"
						role="group"
						aria-label="Audio format"
					>
						<span class="wn-control-label">Format:</span>
						<div class="wn-seg-group">
							<button
								type="button"
								class="wn-seg-item"
								:class="{ 'wn-seg-item-active': audioFormat === 'deep_dive' }"
								@click="audioFormat = 'deep_dive'"
							>
								Deep Dive (2 hosts)
							</button>
							<button
								type="button"
								class="wn-seg-item"
								:class="{ 'wn-seg-item-active': audioFormat === 'debate' }"
								@click="audioFormat = 'debate'"
							>
								Debate (2 hosts)
							</button>
							<button
								type="button"
								class="wn-seg-item"
								:class="{ 'wn-seg-item-active': audioFormat === 'brief' }"
								@click="audioFormat = 'brief'"
							>
								Brief (1 host)
							</button>
						</div>
					</div>

					<div class="wn-generate-row">
						<label class="wn-sr-only" for="wn-focus-input">Optional focus instruction</label>
						<CdxTextInput
							id="wn-focus-input"
							v-model="focusPrompt"
							class="wn-focus-input"
							:placeholder="currentModeSpec.placeholder"
							@keyup.enter="generateArtifact( selectedStudioMode )"
						></CdxTextInput>
						<CdxButton
							action="progressive"
							weight="primary"
							:disabled="studioLoading || !hasSources"
							@click="generateArtifact( selectedStudioMode )"
						>
							Generate {{ currentModeSpec.shortLabel }}
						</CdxButton>
					</div>
				</div>

				<div v-if="studioLoading" class="wn-loading-box wn-mt">
					<p class="wn-muted">
						Generating {{ modeLabel( activeStudioMode ) }}
						<span v-if="activeStudioMode === 'audio'"> (usually 20–40s for neural audio)</span>…
					</p>
					<CdxProgressBar inline></CdxProgressBar>
				</div>

				<CdxMessage
					v-if="studioError"
					type="error"
					:inline="true"
					class="wn-mt">
					{{ studioError }}
				</CdxMessage>

				<CdxMessage
					v-if="skippedPages.length"
					type="warning"
					:inline="true"
					class="wn-mt">
					Skipped unreadable or missing: {{ skippedPages.join( ', ' ) }}
				</CdxMessage>

				<CdxMessage
					v-if="truncatedNotice"
					type="notice"
					:inline="true"
					class="wn-mt">
					Some very long sources were condensed (preserving lead, middle, and conclusion) to fit the 60,000-character context budget.
				</CdxMessage>

				<!-- Generated Artifact Shelf -->
				<div v-if="artifacts.length" class="wn-shelf">
					<div class="wn-shelf-label">
						Generated Artifacts ({{ artifacts.length }})
					</div>
					<div class="wn-shelf-tabs">
						<div
							v-for="art in artifacts"
							:key="art.id"
							class="wn-shelf-tab"
							:class="{ 'wn-shelf-tab-active': activeArtifactId === art.id }"
						>
							<button
								type="button"
								class="wn-shelf-select"
								@click="selectArtifact( art )"
							>
								<span class="wn-shelf-tag">{{ modeLabel( art.mode ) }}</span>
								<span v-if="art.subtitle" class="wn-shelf-name">{{ art.subtitle }}</span>
							</button>
							<button
								type="button"
								class="wn-shelf-remove"
								:aria-label="'Remove ' + art.title"
								@click.stop="removeArtifact( art.id )"
							>
								<CdxIcon :icon="icons.cdxIconClose" size="x-small"></CdxIcon>
							</button>
						</div>
					</div>
				</div>

				<!-- ACTIVE ARTIFACT CANVAS (5 BESPOKE CODEX VIEWS) -->
				<div v-if="activeArtifact" class="wn-canvas">
					<div class="wn-canvas-head">
						<div>
							<h3 class="wn-canvas-title">
								{{ activeArtifact.title }}
							</h3>
							<CdxInfoChip
								v-if="activeArtifact.engine"
								status="success"
								class="wn-mt-xs">
								{{ activeArtifact.engine }}
							</CdxInfoChip>
						</div>
						<div class="wn-canvas-actions">
							<a
								v-if="activeArtifact.audioUrl"
								:href="activeArtifact.audioUrl"
								:download="downloadName( activeArtifact.title )"
								class="wn-download-link"
							>
								<CdxIcon :icon="icons.cdxIconDownload" size="small"></CdxIcon>
								WAV
							</a>
							<CdxButton
								v-if="activeArtifact.text"
								weight="normal"
								@click="copyPlain( activeArtifact.text, activeArtifact.id )"
							>
								<CdxIcon :icon="copiedId === activeArtifact.id ? icons.cdxIconCheck : icons.cdxIconCopy"></CdxIcon>
								{{ copiedId === activeArtifact.id ? 'Copied' : 'Copy' }}
							</CdxButton>
						</div>
					</div>

					<!-- 1. INTERACTIVE CODEX MIND MAP (Expandable CdxAccordion branches + click-to-ask!) -->
					<div v-if="activeArtifact.mode === 'mindmap' && activeArtifact.mindmap" class="wn-mindmap">
						<div class="wn-mindmap-hub">
							<div class="wn-mindmap-hub-top">
								<CdxInfoChip status="notice">
									Concept Map
								</CdxInfoChip>
								<span class="wn-muted">Click any topic chip to ask Research Dialogue</span>
							</div>
							<div class="wn-mindmap-root">
								{{ activeArtifact.mindmap.title }}
							</div>
						</div>

						<div class="wn-mindmap-accordions">
							<CdxAccordion
								v-for="( branch, bi ) in activeArtifact.mindmap.branches"
								:key="bi"
								:open="true"
								class="wn-mm-acc"
							>
								<template #title>
									{{ branch.label }}
								</template>
								<template #description>
									{{ branch.children.length }} subtopics
								</template>
								<div class="wn-mm-children">
									<button
										v-for="( child, ci ) in branch.children"
										:key="ci"
										type="button"
										class="wn-mm-node"
										@click="askFromMindMap( branch.label, child )"
									>
										<span>{{ stripBrackets( child ) }}</span>
										<span class="wn-mm-ask">Ask →</span>
									</button>
								</div>
							</CdxAccordion>
						</div>
					</div>

					<!-- 2. VISUAL CHRONOLOGICAL TIMELINE (Vertical Spine + CdxInfoChip Date Badges) -->
					<div v-else-if="activeArtifact.mode === 'timeline'" class="wn-timeline-wrap">
						<ol v-if="activeTimelineEvents.length" class="wn-timeline">
							<li
								v-for="( ev, ei ) in activeTimelineEvents"
								:key="ei"
								class="wn-tl-item">
								<div class="wn-tl-rail" aria-hidden="true">
									<span class="wn-tl-dot"></span>
								</div>
								<div class="wn-tl-card">
									<CdxInfoChip status="notice" class="wn-tl-date">
										{{ ev.date }}
									</CdxInfoChip>
									<!-- eslint-disable-next-line vue/no-v-html -->
									<div class="wn-tl-body wn-rich" v-html="ev.html"></div>
								</div>
							</li>
						</ol>
						<!-- eslint-disable-next-line vue/no-v-html -->
						<div
							v-else
							class="wn-rich"
							v-html="renderRich( activeArtifact.text, activeArtifact.sources )"></div>
					</div>

					<!-- 3. INTERACTIVE FAQ & STUDY GUIDE (Codex CdxTabs + CdxAccordion Q&A + Quiz!) -->
					<div v-else-if="activeArtifact.mode === 'faq'" class="wn-study-wrap">
						<CdxTabs v-if="activeStudyGuide && activeStudyGuide.hasStructured" v-model:active="studyTab">
							<CdxTab
								v-if="activeStudyGuide.faqs.length"
								name="faqs"
								:label="'FAQ (' + activeStudyGuide.faqs.length + ')'"
							>
								<div class="wn-acc-stack">
									<CdxAccordion
										v-for="( qa, qi ) in activeStudyGuide.faqs"
										:key="qi"
										:open="qi === 0"
									>
										<template #title>
											{{ qa.question }}
										</template>
										<!-- eslint-disable-next-line vue/no-v-html -->
										<div class="wn-rich" v-html="qa.answerHtml"></div>
									</CdxAccordion>
								</div>
							</CdxTab>

							<CdxTab
								v-if="activeStudyGuide.glossary.length"
								name="glossary"
								:label="'Glossary (' + activeStudyGuide.glossary.length + ')'"
							>
								<dl class="wn-glossary-grid">
									<div
										v-for="( item, gi ) in activeStudyGuide.glossary"
										:key="gi"
										class="wn-glossary-card">
										<dt class="wn-glossary-term">
											{{ item.term }}
										</dt>
										<!-- eslint-disable-next-line vue/no-v-html -->
										<dd class="wn-glossary-def wn-rich" v-html="item.defHtml"></dd>
									</div>
								</dl>
							</CdxTab>

							<CdxTab
								v-if="activeStudyGuide.quiz.length"
								name="quiz"
								:label="'Self-Check Quiz (' + activeStudyGuide.quiz.length + ')'"
							>
								<p class="wn-muted wn-mb-sm">
									Try answering each question first, then expand to check yourself:
								</p>
								<div class="wn-acc-stack">
									<CdxAccordion
										v-for="( qz, qzi ) in activeStudyGuide.quiz"
										:key="qzi"
										:open="false"
									>
										<template #title>
											{{ qz.question }}
										</template>
										<template #description>
											Click to reveal answer
										</template>
										<!-- eslint-disable-next-line vue/no-v-html -->
										<div class="wn-rich" v-html="qz.answerHtml"></div>
									</CdxAccordion>
								</div>
							</CdxTab>
						</CdxTabs>
						<!-- eslint-disable-next-line vue/no-v-html -->
						<div
							v-else
							class="wn-rich"
							v-html="renderRich( activeArtifact.text, activeArtifact.sources )"></div>
					</div>

					<!-- 4. STRUCTURED EDITORIAL BRIEFING DOC -->
					<div v-else-if="activeArtifact.mode === 'briefing'" class="wn-briefing-wrap">
						<section
							v-for="sec in activeBriefingSections"
							:key="sec.id"
							class="wn-brief-card"
							:class="{ 'wn-brief-card-highlight': sec.isHighlight }"
						>
							<h4 class="wn-brief-heading">
								{{ sec.title }}
							</h4>
							<!-- eslint-disable-next-line vue/no-v-html -->
							<div class="wn-rich" v-html="sec.html"></div>
						</section>
					</div>

					<!-- 5. AUDIO OVERVIEW PLAYER (Cloud WAV or Browser Multi-Voice Fallback) -->
					<div v-else-if="activeArtifact.mode === 'audio' && activeArtifact.script" class="wn-audio-view">
						<div v-if="activeArtifact.audioUrl" class="wn-player-card">
							<audio
								ref="audioEl"
								controls
								:src="activeArtifact.audioUrl"
								class="wn-audio-player"
								@loadedmetadata="applyPlaybackRate"
							></audio>
							<div class="wn-speed-row">
								<span>Playback speed</span>
								<div class="wn-speed-group">
									<button
										v-for="rate in [ 0.75, 1, 1.25, 1.5, 2 ]"
										:key="rate"
										type="button"
										class="wn-speed-btn"
										:class="{ 'wn-speed-active': playbackRate === rate }"
										@click="setPlaybackRate( rate )"
									>
										{{ rate }}x
									</button>
								</div>
							</div>
						</div>

						<!-- Built-in Browser Multi-Voice Podcast Player (works for Ollama, Anthropic, Azure & offline!) -->
						<div v-else-if="speechSupported" class="wn-player-card wn-browser-player">
							<div class="wn-browser-player-top">
								<div>
									<CdxInfoChip status="notice">
										Browser Multi-Voice Player
									</CdxInfoChip>
									<span v-if="speechPlaying" class="wn-muted wn-ml-sm">
										Speaking turn {{ speechTurnIndex + 1 }} of {{ activeArtifact.script.turns.length }}
									</span>
								</div>
								<div class="wn-browser-player-btns">
									<CdxButton
										action="progressive"
										weight="primary"
										@click="toggleBrowserPodcast"
									>
										<CdxIcon :icon="icons.cdxIconVolumeUp"></CdxIcon>
										{{ speechPlaying ? 'Stop' : 'Play Podcast' }}
									</CdxButton>
								</div>
							</div>
							<div class="wn-speed-row">
								<span>Playback speed</span>
								<div class="wn-speed-group">
									<button
										v-for="rate in [ 0.75, 1, 1.25, 1.5, 2 ]"
										:key="rate"
										type="button"
										class="wn-speed-btn"
										:class="{ 'wn-speed-active': playbackRate === rate }"
										@click="setPlaybackRate( rate )"
									>
										{{ rate }}x
									</button>
								</div>
							</div>
						</div>
						<p v-else class="wn-muted">
							Audio playback is not supported in this browser; transcript shown below.
						</p>

						<CdxButton
							weight="quiet"
							class="wn-transcript-toggle"
							@click="showTranscript = !showTranscript"
						>
							{{ showTranscript ? 'Hide transcript' : 'Show transcript' }}
							({{ activeArtifact.script.turns.length }} turns)
						</CdxButton>

						<div v-if="showTranscript" class="wn-script">
							<div
								v-for="( turn, idx ) in activeArtifact.script.turns"
								:key="idx"
								class="wn-turn"
								:class="{
									'wn-turn-sam': turn.speaker === 'Sam',
									'wn-turn-speaking': speechPlaying && speechTurnIndex === idx
								}"
							>
								<span class="wn-speaker">{{ turn.speaker }}</span>
								<p>{{ turn.text }}</p>
							</div>
						</div>
					</div>

					<!-- Fallback rich renderer -->
					<!-- eslint-disable-next-line vue/no-v-html -->
					<div
						v-else
						class="wn-rich"
						v-html="renderRich( activeArtifact.text, activeArtifact.sources )"></div>

					<div v-if="activeArtifact.sources && activeArtifact.sources.length" class="wn-citations wn-mt">
						<span class="wn-cite-label">Sources:</span>
						<a
							v-for="src in activeArtifact.sources"
							:key="src.title"
							:href="src.href"
							target="_blank"
							rel="noopener noreferrer"
							class="wn-citation-chip"
						>
							<CdxIcon :icon="icons.cdxIconReference" size="x-small"></CdxIcon>
							{{ src.title }}
						</a>
					</div>
				</div>

				<div v-else-if="!studioLoading && !studioError" class="wn-studio-empty">
					<p class="wn-studio-empty-title">
						Ready to synthesize {{ activeSourceCount }} source(s)
					</p>
					<p class="wn-muted">
						Pick a format above and click <strong>Generate</strong>. Briefings, FAQs, timelines, mind maps, and audio podcasts each render in their own interactive Codex view.
					</p>
				</div>
			</section>
		</div>

		<!-- CODEX SOURCE MANAGER DIALOG -->
		<CdxDialog
			v-model:open="sourcesDialogOpen"
			title="Manage Studio Sources"
			subtitle="Choose which wiki pages or category ground your dialogue and studio artifacts."
			:use-close-button="true"
			:primary-action="{ label: 'Done', actionType: 'progressive' }"
			@primary="sourcesDialogOpen = false"
		>
			<div class="wn-dialog-body">
				<div class="wn-dialog-toolbar">
					<label class="wn-sr-only" for="wn-dialog-filter">Filter available wiki pages</label>
					<CdxTextInput
						id="wn-dialog-filter"
						v-model="sourceFilter"
						name="wn-dialog-filter"
						placeholder="Filter available wiki pages…"
						class="wn-dialog-search"
					></CdxTextInput>
					<CdxInfoChip status="notice">
						{{ activeSourceCount }} selected
					</CdxInfoChip>
					<div class="wn-dialog-bulk">
						<CdxButton weight="quiet" @click="selectAllVisible">
							Select all
						</CdxButton>
						<CdxButton
							weight="quiet"
							action="destructive"
							@click="clearSources">
							Clear
						</CdxButton>
					</div>
				</div>

				<div class="wn-dialog-list">
					<div
						v-for="title in filteredPages"
						:key="title"
						class="wn-dialog-row"
						:class="{ 'wn-dialog-row-active': selectedPages.includes( title ) }"
					>
						<CdxCheckbox
							:model-value="selectedPages.includes( title )"
							@update:model-value="togglePage( title )"
						>
							{{ title }}
						</CdxCheckbox>
					</div>
					<p v-if="!filteredPages.length" class="wn-muted">
						No matching pages. Add any wiki page title below.
					</p>
				</div>

				<div class="wn-dialog-add">
					<label class="wn-field-label" for="wn-custom-page">Add any wiki page by title</label>
					<div class="wn-inline-field">
						<CdxTextInput
							id="wn-custom-page"
							v-model="customPageInput"
							placeholder="e.g. Main Page"
							@keyup.enter="addCustomPage"
						></CdxTextInput>
						<CdxButton action="progressive" @click="addCustomPage">
							<CdxIcon :icon="icons.cdxIconAdd"></CdxIcon>
							Add
						</CdxButton>
					</div>

					<label class="wn-field-label" for="wn-category-input">Optional category scope</label>
					<CdxTextInput
						id="wn-category-input"
						v-model="category"
						placeholder="e.g. Cities"
					></CdxTextInput>
				</div>
			</div>
		</CdxDialog>
	</div>
</template>

<script>
const {
	CdxAccordion,
	CdxButton,
	CdxCheckbox,
	CdxDialog,
	CdxIcon,
	CdxInfoChip,
	CdxTab,
	CdxTabs,
	CdxTextInput,
	CdxMessage,
	CdxProgressBar
} = require( '../../codex.js' );
const icons = require( '../../icons.json' );
const formatters = require( '../formatters.js' );

// @vue/component
module.exports = {
	name: 'StudioApp',
	components: {
		CdxAccordion,
		CdxButton,
		CdxCheckbox,
		CdxDialog,
		CdxIcon,
		CdxInfoChip,
		CdxTab,
		CdxTabs,
		CdxTextInput,
		CdxMessage,
		CdxProgressBar
	},
	data() {
		const suggested = mw.config.get( 'wgWandaStudioSuggestedPages' ) || [];
		return {
			icons,
			sourcesDialogOpen: false,
			availablePages: suggested.slice(),
			selectedPages: suggested.slice( 0, 2 ),
			sourceFilter: '',
			customPageInput: '',
			category: '',
			question: '',
			chatMessages: [],
			chatLoading: false,
			selectedStudioMode: 'audio',
			audioFormat: 'deep_dive',
			focusPrompt: '',
			studioLoading: false,
			activeStudioMode: '',
			studioError: '',
			skippedPages: [],
			truncatedNotice: false,
			artifacts: [],
			activeArtifactId: '',
			studyTab: 'faqs',
			copiedId: '',
			showTranscript: true,
			playbackRate: 1,
			speechPlaying: false,
			speechTurnIndex: -1,
			speechSupported: typeof window !== 'undefined' && 'speechSynthesis' in window,
			studioModes: [
				{
					id: 'audio',
					label: 'Audio Overview',
					shortLabel: 'Audio',
					icon: icons.cdxIconVolumeUp,
					placeholder: "Optional podcast focus (e.g. 'compare landmarks' or 'explain simply')"
				},
				{
					id: 'briefing',
					label: 'Briefing Doc',
					shortLabel: 'Briefing',
					icon: icons.cdxIconArticle,
					placeholder: "Optional briefing focus (e.g. 'executive summary for editors')"
				},
				{
					id: 'faq',
					label: 'FAQ & Study Guide',
					shortLabel: 'Study Guide',
					icon: icons.cdxIconHelpNotice,
					placeholder: "Optional study focus (e.g. 'quiz questions for beginners')"
				},
				{
					id: 'timeline',
					label: 'Timeline',
					shortLabel: 'Timeline',
					icon: icons.cdxIconHistory,
					placeholder: "Optional timeline focus (e.g. 'key career milestones')"
				},
				{
					id: 'mindmap',
					label: 'Mind Map',
					shortLabel: 'Mind Map',
					icon: icons.cdxIconArticles,
					placeholder: "Optional mind map focus (e.g. 'group by theme')"
				}
			],
			starterPrompts: [
				'Summarize the key facts across these pages',
				'What dates or milestones are mentioned?',
				'Are there any contradictions between these pages?'
			]
		};
	},
	computed: {
		filteredPages() {
			const q = this.sourceFilter.trim().toLowerCase();
			if ( !q ) {
				return this.availablePages;
			}
			return this.availablePages.filter( ( p ) => p.toLowerCase().includes( q ) );
		},
		activeSourceCount() {
			return this.selectedPages.length + ( this.category.trim() ? 1 : 0 );
		},
		hasSources() {
			return this.selectedPages.length > 0 || this.category.trim().length > 0;
		},
		activeArtifact() {
			return this.artifacts.find( ( a ) => a.id === this.activeArtifactId ) || null;
		},
		currentModeSpec() {
			return this.studioModes.find( ( m ) => m.id === this.selectedStudioMode ) || this.studioModes[ 0 ];
		},
		activeBriefingSections() {
			if ( !this.activeArtifact || this.activeArtifact.mode !== 'briefing' ) {
				return [];
			}
			return formatters.parseBriefingSections( this.activeArtifact.text, this.activeArtifact.sources );
		},
		activeTimelineEvents() {
			if ( !this.activeArtifact || this.activeArtifact.mode !== 'timeline' ) {
				return [];
			}
			return formatters.parseTimelineEvents( this.activeArtifact.text, this.activeArtifact.sources );
		},
		activeStudyGuide() {
			if ( !this.activeArtifact || this.activeArtifact.mode !== 'faq' ) {
				return null;
			}
			return formatters.parseStudyGuide( this.activeArtifact.text, this.activeArtifact.sources );
		}
	},
	methods: {
		renderRich( text, sources ) {
			return formatters.renderRichText( text, sources );
		},
		stripBrackets( text ) {
			return String( text || '' ).replace( /\s*\[[^\]]+\]/g, '' ).trim();
		},
		citationInfo( msg ) {
			const sources = msg.sources || [];
			const textLower = String( msg.text || '' ).toLowerCase();
			const cited = sources.filter( ( s ) => s && s.title && textLower.includes( s.title.toLowerCase() ) );
			if ( cited.length ) {
				return { label: 'Cited:', items: cited };
			}
			return { label: 'Sources consulted:', items: sources };
		},
		selectArtifact( art ) {
			this.stopBrowserPodcast();
			this.activeArtifactId = art.id;
			this.selectedStudioMode = art.mode;
		},
		removeArtifact( id ) {
			if ( this.activeArtifactId === id ) {
				this.stopBrowserPodcast();
			}
			const idx = this.artifacts.findIndex( ( a ) => a.id === id );
			if ( idx < 0 ) {
				return;
			}
			this.artifacts.splice( idx, 1 );
			if ( this.activeArtifactId === id ) {
				this.activeArtifactId = this.artifacts.length ? this.artifacts[ 0 ].id : '';
			}
		},
		togglePage( title ) {
			const idx = this.selectedPages.indexOf( title );
			if ( idx >= 0 ) {
				this.selectedPages.splice( idx, 1 );
			} else {
				this.selectedPages.push( title );
			}
		},
		selectAllVisible() {
			const set = new Set( this.selectedPages.concat( this.filteredPages ) );
			this.selectedPages = Array.from( set );
		},
		clearSources() {
			this.selectedPages = [];
			this.category = '';
		},
		addCustomPage() {
			const title = this.customPageInput.trim();
			if ( !title ) {
				return;
			}
			if ( !this.availablePages.includes( title ) ) {
				this.availablePages.unshift( title );
			}
			if ( !this.selectedPages.includes( title ) ) {
				this.selectedPages.push( title );
			}
			this.customPageInput = '';
		},
		modeLabel( mode ) {
			const labels = {
				briefing: 'Briefing Doc',
				faq: 'FAQ & Study Guide',
				timeline: 'Timeline',
				mindmap: 'Mind Map',
				audio: 'Audio Overview',
				qa: 'Answer'
			};
			return labels[ mode ] || mode;
		},
		downloadName( title ) {
			const slug = String( title || 'wanda-podcast' )
				.toLowerCase()
				.replace( /[^a-z0-9]+/g, '-' )
				.replace( /^-|-$/g, '' );
			return ( slug || 'wanda-podcast' ) + '.wav';
		},
		createApi() {
			return new mw.Api( { ajax: { timeout: 240000 } } );
		},
		askStarter( prompt ) {
			this.question = prompt;
			this.sendChat();
		},
		askFromMindMap( branch, child ) {
			const cleanBranch = this.stripBrackets( branch );
			const cleanChild = this.stripBrackets( child );
			this.question = `Explain "${ cleanChild }" in the context of "${ cleanBranch }" based on the selected sources.`;
			this.sendChat();
		},
		async sendChat() {
			const q = this.question.trim();
			if ( !q || !this.hasSources || this.chatLoading ) {
				return;
			}
			const priorHistory = this.chatMessages
				.slice( -6 )
				.map( ( m ) => ( { role: m.role, text: m.text } ) );
			this.chatMessages.push( { role: 'user', text: q } );
			this.question = '';
			this.chatLoading = true;
			try {
				const data = await this.createApi().post( {
					action: 'wandastudio',
					format: 'json',
					formatversion: 2,
					mode: 'qa',
					pages: this.selectedPages.join( '\n' ),
					category: this.category.trim(),
					question: q,
					history: priorHistory.length ? JSON.stringify( priorHistory ) : ''
				} );
				this.skippedPages = data.skipped || [];
				this.truncatedNotice = Boolean( data.truncated );
				this.chatMessages.push( {
					role: 'bot',
					text: data.text || 'No answer returned.',
					sources: data.sources || []
				} );
			} catch ( err ) {
				const detail = err === 'http' ? 'Request timed out or failed.' : 'Unable to reach Wanda API.';
				this.chatMessages.push( { role: 'bot', text: 'Error: ' + detail, sources: [] } );
			} finally {
				this.chatLoading = false;
			}
		},
		async generateArtifact( mode ) {
			if ( !this.hasSources || this.studioLoading ) {
				return;
			}
			this.studioLoading = true;
			this.activeStudioMode = mode;
			this.studioError = '';
			this.skippedPages = [];
			try {
				const data = await this.createApi().post( {
					action: 'wandastudio',
					format: 'json',
					formatversion: 2,
					mode,
					pages: this.selectedPages.join( '\n' ),
					category: this.category.trim(),
					focus: this.focusPrompt.trim(),
					audioformat: this.audioFormat
				} );
				this.skippedPages = data.skipped || [];
				this.truncatedNotice = Boolean( data.truncated );
				if ( !data.ok ) {
					this.studioError = data.text || 'Unable to generate output.';
					return;
				}
				const modeTitle = this.modeLabel( mode );
				const fullTitle = ( data.script && data.script.title ) ||
					( data.mindmap && data.mindmap.title ) ||
					modeTitle;
				const isDuplicateTitle = fullTitle.trim().toLowerCase() === modeTitle.trim().toLowerCase();
				const subtitle = isDuplicateTitle ?
					`${ this.activeSourceCount } source${ this.activeSourceCount === 1 ? '' : 's' }` :
					( fullTitle.length > 26 ? fullTitle.slice( 0, 26 ) + '…' : fullTitle );
				const artifact = {
					id: mode + '_' + Date.now(),
					mode,
					title: fullTitle,
					subtitle,
					text: data.text || '',
					sources: data.sources || [],
					mindmap: data.mindmap || null,
					script: data.script || null,
					audioUrl: ( data.audio && data.audio.data && data.audio.mime ) ?
						'data:' + data.audio.mime + ';base64,' + data.audio.data :
						'',
					engine: ( data.audio && data.audio.engine ) || ''
				};
				this.artifacts.unshift( artifact );
				this.activeArtifactId = artifact.id;
				this.showTranscript = true;
			} catch ( err ) {
				this.studioError = err === 'http' ?
					'Request timed out or failed (HTTP error).' :
					'Request failed. Please check Wanda LLM settings.';
			} finally {
				this.studioLoading = false;
			}
		},
		setPlaybackRate( rate ) {
			this.playbackRate = rate;
			this.applyPlaybackRate();
		},
		applyPlaybackRate() {
			if ( this.$refs.audioEl ) {
				this.$refs.audioEl.playbackRate = this.playbackRate;
			}
		},
		stopBrowserPodcast() {
			if ( this.speechSupported && window.speechSynthesis ) {
				window.speechSynthesis.cancel();
			}
			this.speechPlaying = false;
			this.speechTurnIndex = -1;
		},
		toggleBrowserPodcast() {
			if ( this.speechPlaying ) {
				this.stopBrowserPodcast();
				return;
			}
			if ( !this.speechSupported || !this.activeArtifact || !this.activeArtifact.script ) {
				return;
			}
			const turns = this.activeArtifact.script.turns || [];
			if ( !turns.length ) {
				return;
			}
			window.speechSynthesis.cancel();
			const voices = window.speechSynthesis.getVoices().filter( ( v ) => /^en/i.test( v.lang ) );
			const alexVoice = voices[ 0 ] || null;
			const samVoice = voices[ 1 ] || voices[ 0 ] || null;

			this.speechPlaying = true;
			const speakTurn = ( idx ) => {
				if ( !this.speechPlaying || idx >= turns.length ) {
					this.stopBrowserPodcast();
					return;
				}
				this.speechTurnIndex = idx;
				const turn = turns[ idx ];
				const utter = new SpeechSynthesisUtterance( turn.text );
				utter.rate = this.playbackRate;
				utter.pitch = turn.speaker === 'Sam' ? 1.08 : 0.96;
				if ( turn.speaker === 'Sam' && samVoice ) {
					utter.voice = samVoice;
				} else if ( alexVoice ) {
					utter.voice = alexVoice;
				}
				utter.onend = () => speakTurn( idx + 1 );
				utter.onerror = () => this.stopBrowserPodcast();
				window.speechSynthesis.speak( utter );
			};
			speakTurn( 0 );
		},
		copyPlain( text, id ) {
			if ( !text || !navigator.clipboard ) {
				return;
			}
			// eslint-disable-next-line compat/compat
			navigator.clipboard.writeText( text ).then( () => {
				this.copiedId = id;
				setTimeout( () => {
					if ( this.copiedId === id ) {
						this.copiedId = '';
					}
				}, 1800 );
			} );
		}
	},
	watch: {
		sourcesDialogOpen( isOpen ) {
			if ( isOpen ) {
				this.sourceFilter = '';
			}
		},
		activeStudyGuide( sg ) {
			if ( !sg ) {
				return;
			}
			if ( sg.faqs.length ) {
				this.studyTab = 'faqs';
			} else if ( sg.glossary.length ) {
				this.studyTab = 'glossary';
			} else if ( sg.quiz.length ) {
				this.studyTab = 'quiz';
			}
		}
	},
	beforeUnmount() {
		this.stopBrowserPodcast();
	}
};
</script>
