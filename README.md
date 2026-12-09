# TYPO3 AI Suite

The AI Suite optimizes the workflow of project managers, agencies and freelancers by using the latest AI technologies. It seamlessly integrates a wide variety of AI providers directly into the TYPO3 backend, so editors generate, translate and optimize content without ever leaving TYPO3.

It covers the everyday editorial chores that scale badly by hand: image and page metadata (single records and in bulk), content translation, **Easy Language** rewrites for accessible copy, content creation and rewriting, AI image generation, and whole page-tree generation. Long-running jobs run asynchronously through the built-in **TaskEngine**, and access is gated per feature and per AI model through TYPO3 backend-group permissions. SEO and accessibility audits, translation on save, usage statistics and an overview of AI-generated content round it off.

Two optional extensions build on it: an [MCP server](#mcp-server-optional-sub-extension) that lets external AI clients work in TYPO3, and [ChEddi](#cheddi-optional-editor-assistant), an AI assistant inside the backend.

> 💬 Join us on Slack: [#ai-suite on TYPO3 Slack](https://typo3.slack.com/archives/C05QAN1KNVD) to follow development, raise issues or shape the roadmap.

> **Version-agnostic README.** AI Suite is maintained as parallel branches for the actively supported TYPO3 majors. This file intentionally avoids hardcoded version numbers so it down-merges unchanged. For the exact supported TYPO3 and PHP versions of the branch you are on, read `composer.json` (`require`) and `ext_emconf.php` (`constraints.depends`).

## What you can do with it

- 🏷️ **Generate page metadata** (SEO title, description, abstract, Open Graph / Twitter cards) for a single page or in bulk over a whole page subtree.
- 🖼️ **Generate file metadata** (alternative text, title, description) for images, single file or for every file in a folder. Optionally auto-generate on upload.
- ✍️ **Create & optimize content**: full content elements from a prompt in the new content element wizard, and AI rework of existing copy in the rich text editor (free prompt or prompt template).
- 🌍 **Translate anything**: single records, whole pages, file metadata or list selections, with DeepL glossary sync, FlexForm field translation and link titles that keep their target.
- 🧱 **Generate complete page trees** from a single prompt, with page metadata and content inside the new pages.
- 🎨 **Generate AI images** straight into FAL, ready to be referenced as a real `sys_file`.
- 📰 **Generate news records** (when EXT:news is present) via a **News with AI** button in the list module.
- 🔎 **Audit pages**: SEO, accessibility (WCAG), question coverage, content gap, topic clusters and competitors, stored per page and language, reachable from the page-tree context menu, with a score tile in the page module, CSV export for SEO and accessibility and a dashboard widget.
- 🔁 **Translate on save**: content elements are translated into all site languages automatically when they are saved (`enableAutoTranslateOnSave`).
- 📊 **Statistics & AI transparency**: usage per month and model, an *AI content* overview of everything an AI feature wrote, and an *About this AI system* page (see [Transparency](#transparency-of-ai-generated-content-eu-ai-act-art-50)).
- 🧠 **CKEditor AI plugins**: an AI assistant and an Easy Language assistant right inside the RTE.
- 🧩 **Reusable prompt templates & global instructions**: capture house style once and apply it to the pages or folders it is meant for.
- ⏱️ **Background processing via TaskEngine**: long-running batches get an async task; results come back as suggestions you review and apply.
- ⚙️ **WorkflowManager**: run mass actions (bulk metadata / translation) across many records at once.
- 🖥️ **CLI & Scheduler**: kick off and process workflows headless for fully automated pipelines.
- 🔐 **Per-feature and per-model permissions**: every capability and every AI model is gated by TYPO3 backend-group flags.

## AI capabilities & available models

The set of models offered to a given backend user depends on the AI-model permissions configured on their backend group (see [Backend-group permissions](#backend-group-permissions)) and on what your license / API keys unlock. Model names below name provider and model; the labels in the backend can be shorter.

| Capability | Where in the backend | Models |
|---|---|---|
| **Page metadata** (SEO, OG, Twitter) | SEO field controls, page-tree context menu, WorkflowManager, TaskEngine | OpenAI (ChatGPT), Anthropic/Claude, Mittwald (Ministral-3-14B-Instruct-2512), Meta Llama-3.3 (70B-Instruct) |
| **File / image metadata** (alt, title, description) | File list, file metadata field controls, auto-on-upload | OpenAI Vision, Mittwald (Ministral-3-14B-Instruct-2512 Vision) |
| **Content generation** (tt_content) | New content element wizard (AI Suite Content tab) | OpenAI (ChatGPT), Anthropic/Claude, Mittwald (Ministral-3-14B-Instruct-2512), Meta Llama-3.3 (70B-Instruct) |
| **Page-tree generation** | Backend module page-tree wizard | OpenAI (ChatGPT), Anthropic/Claude, Mittwald (Ministral-3-14B-Instruct-2512), Meta Llama-3.3 (70B-Instruct) |
| **Translation** (records, pages, file metadata) | Localization wizard, list wizard, file metadata | DeepL, Google Translate, OpenAI (ChatGPT), Anthropic/Claude, Mittwald (Ministral-3-14B-Instruct-2512) |
| **Easy Language** (accessibility rewrites) | CKEditor Easy Language plugin | OpenAI (ChatGPT), Anthropic/Claude, Meta Llama-3.3 (70B-Instruct) or an [own model](#bring-your-own-model), configurable via `easyLanguageLibrary` |
| **DeepL glossary sync** | Glossary sync button in the list module | DeepL |
| **Image generation** | Image generation buttons on image fields and in the file list | GPT Image (OpenAI), Midjourney, Flux |
| **Audits** (SEO, accessibility, GEO questions, content gap, topic clusters, competitors) | Audit module, page-tree context menu, page module tile | AutoDudes audit infrastructure; the text analysis runs on the model chosen per run or on `auditDefaultTextModel` |
| **Translation on save** | Page module, CLI or directly on save (`autoTranslateMode`) | OpenAI (ChatGPT), DeepL, Google Translate, Anthropic/Claude, Mittwald (Ministral-3-14B-Instruct-2512) or an [own model](#bring-your-own-model), via `autoTranslateModel` |
| **ChEddi chat** (optional extension) | Drawer on every backend page | OpenAI GPT-5.6 Luna, IONOS Qwen3.5-397B-A17B, IONOS Qwen3.8-27B, Claude Haiku 5.5, Claude Sonnet 5.5 |

You can run these models through the AutoDudes credit system (a single API key, see [Licensing & credits](#licensing--credits)) or bring your own provider keys (BYOK). With a booked [own model endpoint](#bring-your-own-model) (BYOM), the models you add as records appear next to these in metadata, translation, content, page-tree and image generation, in the rich-text editor (AI assistant, Easy Language) and in ChEddi; file metadata only when the booking includes vision. BYOM is not offered for audits and Midjourney.

## Backend module

AI Suite adds a dedicated backend module whose dashboard gives access to the main areas (each gated by its own permission, except *About this AI system*):

| Area | Purpose |
|---|---|
| **WorkflowManager** | Run tasks instantly, e.g. metadata generation for pages and/or images as well as translations. A link can prefill the form through `aiSuitePreselect[...]` (field, depth, language, translation scope, only untranslated pages); it starts nothing, and every value is checked against the user's permissions. |
| **TaskEngine** | Monitor and manage background tasks, e.g. the processing of bulk metadata generation or translations. |
| **Global instructions** | Instructions applied to the prompts for a whole site, or for selected pages or folders (optionally their subtree). |
| **Prompt templates** | Reusable, editable prompt templates for recurring generation tasks. |
| **Page tree** | Generate a page tree (optionally including page metadata and content) from a prompt. |
| **Agencies** | Special-purpose helpers, currently translating, validating and writing XLF files. |
| **Settings** | Global extension configuration, e.g. AI Suite API Key, GDPR mode or directory protection. |
| **Audit** | Run and review SEO, accessibility and further page audits; export SEO and accessibility results as CSV. Other extensions can add actions to a finding through `AuditFindingActionsEvent`. |
| **Statistics** | Usage per month and model, as reported by the AI Suite Server. |
| **AI content** | Everything an AI feature wrote, with its edit state since generation (see [Transparency](#transparency-of-ai-generated-content-eu-ai-act-art-50)). |
| **About this AI system** | Provider and roles under the EU AI Act. |
| **Setup** | Admins only: a step-by-step setup of the connection (API key with connection test, own provider keys on plans that use them), data protection, automation, own models (BYOM), a backend user group with its AI Suite modules, permissions and records and, when installed, MCP and ChEddi. Each step is saved when you continue and can be skipped if optional, or marked as done right in the overview; reopening shows the current values, and the dashboard card shows how many steps are done; until the database schema is up to date the card is hidden, so run **Analyze Database Structure** first. Changing the server address, the GDPR mode, the HTTP basic authentication or a key asks for the password again (TYPO3 sudo mode, valid for 15 minutes for Setup and Settings). It never starts on its own. Other extensions add steps through `CollectOnboardingStepsEvent`. |

AI Suite also adds a module under **File** (TYPO3 v14: **Media**) for file metadata generation and translation in bulk and, for admins, a CLI overview under **Admin Tools**. A toolbar item (`enable_toolbar_stats_item`) shows the credits at a glance (**Pack** = one-off credits remaining, **Plan** = subscription credits used).

## Requirements

AI Suite is maintained as one branch per TYPO3 major. Pick the AI Suite line that matches your TYPO3 version:

| AI Suite | TYPO3 | PHP |
|---|---|---|
| **14.x** | 14.3.0 to 14.9.99 | 8.2 to 8.4 |
| **13.x** | 13.4.1 to 13.4.99 | 8.2 to 8.4 |
| **12.x** | 12.4.11 to 12.4.99 | 8.1 to 8.4 |

AI Suite also needs:

- TYPO3 system extensions: `backend`, `filelist`, `fluid`, `reports`, `rte-ckeditor`, `seo`.
- An **AI Suite API key** (from [autodudes.de](https://www.autodudes.de/)) for the credit-based providers, **or** your own provider keys (BYOK).

**Suggested**

- `b13/container`: content elements inside containers are handled as first-class records.
- `typo3/cms-scheduler`: required for headless / scheduled background-task processing (see [CLI & Scheduler](#cli--scheduler)).
- `typo3/cms-dashboard`: adds the audit score widget.

**Conflicts**

- `passionweb/ai-seo-helper`: superseded by AI Suite's metadata features.

## Installation

```bash
composer require autodudes/ai-suite
vendor/bin/typo3 extension:setup
```

Or install via the **TYPO3 Extension Repository (TER)**, then run the database analyzer.

**Quickstart**

1. [Install the extension](https://www.autodudes.de/en/documentation/ai-suite/for-administrators/installation) via Composer or TER.
2. Get an API key at [autodudes.de](https://www.autodudes.de/) (or prepare your own provider keys for BYOK).
3. Add the key under **Web (TYPO3 v14: Content) → AI Suite → Settings** (or **Admin Tools → Settings → Extension Configuration → `ai_suite`**).
4. Update the database under **Admin Tools → Maintenance → Analyze Database Structure**.
5. Grant the relevant AI Suite feature and model permissions on the backend groups that should use it. Admins can do steps 3 and 5 in the **Setup** area of the backend module instead: it stores the key, tests the connection and sets up a backend user group. A new group starts with every feature selected except administration (settings, agencies), the MCP access rights (`enable_mcp_*`) and background workflow execution (`enable_cli_workflow_execution`), which have to be chosen explicitly; check the selection before assigning users to it.
6. Enjoy the AI Suite.

The extension ships a page TSconfig that sets `TCEMAIN.translateToMessage` to an empty value, so a
localized record no longer carries TYPO3's `[Translate to <language>:]` prefix. Override it in your
own page TSconfig if you want the prefix back.

## Licensing & credits

AI Suite can drive AI providers two ways:

- **AutoDudes credits (single key).** One AI Suite API key unlocks every integrated provider; usage is billed against credits. Credits come as **Packs** (one-off, no subscription) and **Plans** (credits in a monthly/yearly subscription). The backend toolbar and dashboard show the remaining Pack credits and the Plan credits used.
- **Bring your own keys (BYOK).** Configure your own provider keys (OpenAI, Anthropic, IONOS AI Model Hub for Flux and the IONOS models, Mittwald AI Model Hub, DeepL, Google Translate, Midjourney, and Staan for ChEddi's web research) in the extension configuration. Requests still go through the AI Suite Server, which uses your keys under your own contracts.
- **Bring your own model (BYOM).** AutoDudes books one or more OpenAI-compatible endpoints of your own (for example OpenRouter, Langdock, Azure OpenAI or Telekom BusinessGPT) on your AI Suite API key, see [Bring your own model](#bring-your-own-model). Requests that use only such models spend no credits, alongside a Pack, Plan or subscription on the same key.

See [autodudes.de](https://www.autodudes.de/) for current packages and pricing.

## Configuration

All settings live under **Admin Tools → Settings → Extension Configuration → `ai_suite`** and are also reachable from the backend module's **Settings** area (when the `Global Settings` permission is granted). Sensitive values (API keys, passwords) are masked in the module UI.

`aiSuiteApiKey`, the provider keys under [Bring your own keys](#bring-your-own-keys) (except `staanApiKey`), `deeplApiMode` and `mediaStorageFolder` can also be overridden per backend group, in the group record. The override applies to non-admin users; admins always use the extension configuration.

### AI Suite API

| Setting | Default | Description |
|---|---|---|
| `aiSuiteApiKey` | _(empty)_ | Your AutoDudes AI Suite license key. Required for the credit-based providers. |
| `aiSuiteServer` | `https://api.autodudes.de/` | AI Suite server endpoint. Change only for self-hosted / proxied setups. Must start with `https://`: the extension sends the API key with every request, so it refuses to save or call a plain `http://` URL. Changing it in the AI Suite settings or the setup asks for the password again. |
| `aiSuiteSystemDomain` | _(empty)_ | Domain this installation is licensed for. When set, it is sent for every site, so one license covers all sites of a multi-site setup (e.g. microsites edited from one backend). Also needed for CLI and cron runs, where no HTTP host is available; empty detects it from the backend host or the site configuration. |

### Translation

| Setting | Default | Description |
|---|---|---|
| `translateFlexFormFields` | `1` | Also translate FlexForm field values, not just regular columns. |
| `translatePlainHtml` | `0` | Also translate the markup of "Plain HTML" content elements (`bodytext` of CType `html`). The translation is written unfiltered and rendered in the frontend as it is, so a manipulated answer could place a script there. Off: the field is neither sent nor written. |
| `easyLanguageLibrary` | `ChatGPT` | Model used for Easy Language rewrites (`ChatGPT`, `Anthropic`, `AiSuiteTextUltimate` / Meta Llama-3.3, or an own model as `Byom<uid>`). |
| `disableTranslationFunctionality` | `0` | Master switch that unregisters the translation decorators (`DatabaseRecordList` and the core's page-localization handler) and the translation DataHandler hooks, translation on save included. |
| `enableAutoTranslateOnSave` | `0` | Translate content elements into all site languages automatically when they are saved. |
| `autoTranslateMode` | `pageModule` | `pageModule` applies finished translations when the page module is opened (status shown in the page tree), `cli` hands the translation to `ai-suite:process-tasks` (needs EXT:scheduler, an active Scheduler task for that command and `enable_cli_workflow_execution` for the saving editor), `direct` translates synchronously on save (blocks the save, only for few languages). |
| `autoTranslateNewElementsOnly` | `0` | Only newly created content elements are translated on save. Later changes to an element are not carried into its existing translations, so translations corrected by hand are kept. |
| `autoTranslateModel` | `ChatGPT` | Model used for translation on save (`ChatGPT`, `Deepl`, `GoogleTranslate`, `Anthropic`, `MittwaldMinistral14B`, or an own model as `Byom<uid>`). |
| `autoTranslateMaxElementsPerSave` | `15` | Safety cap per save: a save that changes more elements skips automatic translation and notifies the editor. `0` = no limit. |

### Metadata

| Setting | Default | Description |
|---|---|---|
| `metadataSuggestionCount` | `5` | Number of suggestions generated per metadata request (1 to 5). |
| `metadataAutogenerateTitle` | _(off)_ | Auto-generate image titles on upload. |
| `metadataAutogenerateAlternative` | _(off)_ | Auto-generate alternative text on upload. |
| `metadataAutogenerateModel` | `Vision` | Model used for auto-generated file metadata; it must read images (`Vision`, `MittwaldMinistral14BVision`, or an own model as `ByomVision<uid>`). |
| `metadataAutogenerateApproach` | `taskEngine` | `taskEngine` queues suggestions for review; `saveDirectly` writes the first suggestion immediately. |
| `metadataAutogeneratePrompt` | _(empty)_ | Own prompt for file metadata generated on upload; replaces the predefined instruction. |
| `minPlausiblePageContentLength` | `100` | Minimum length in bytes of the fetched page HTML, markup included (it must also contain `<html` or `<body`). A shorter answer counts as no usable page content and is not sent for page metadata generation. |

### Media

| Setting | Default | Description |
|---|---|---|
| `mediaStorageFolder` | _(empty)_ | Target FAL folder for AI-generated images, as a folder name or a combined identifier such as `1:/user_upload/ai-images`; it is created if missing. Empty = `ai-images`, below the default folder of the default storage for admins and below the first file mount for editors. |

### GDPR

| Setting | Default | Description |
|---|---|---|
| `forceGdpa` | `0` | Offer only GDPR-compliant models. The flag goes with every request, and the AI Suite Server refuses any other model, including one it does not know. Off by default, see [Risks to know before use](#risks-to-know-before-use). |

The extension sends no IP addresses of editors to the AI Suite Server. API keys stored in backend groups are masked in the form. Errors are logged with the exception object (PSR-3); TYPO3's file writer adds its stack trace, which contains argument values (content, keys) unless PHP's `zend.exception_ignore_args` is on, as it is in `php.ini-production`. Keep it on in production.

### AI Act / provenance

| Setting | Default | Description |
|---|---|---|
| `provenanceTracking` | `1` | Record which records an AI feature wrote (the register behind the evidence and the backend badges). |
| `provenanceDiscloseTranslations` | `0` | Disclose AI translations as AI-generated as well. They are recorded either way; a faithful translation arguably preserves the semantics and is exempt. |
| `provenanceShowLabels` | `1` | Show the marking in the backend: the badge in the page module and the notice above the fields an AI feature filled. Off keeps the register and the machine-readable image marking; it only stops labelling what editors see. |

Generated images carry an IPTC `DigitalSourceType`, written by the AI Suite Server when it creates
the image: that marking is the provider's own obligation under Art. 50(2) and is not switchable. AI
Suite stores the bytes unchanged, so that marking and a C2PA manifest a provider embedded survive.

Four things to know about how these interact:

- `provenanceTracking = 0` switches everything off at once, including the register, so nothing is
  labelled anywhere. `provenanceShowLabels = 0` keeps the evidence and stops only the backend labels.
- Frontend labelling is not covered by either. It needs `autodudes/ai-suite-transparency` installed
  **and** its site set included; without that nothing is output on the website.
- A record stops being labelled once a human rewrites the fields the AI wrote. The register entry
  stays, and the *AI content* module still lists it as edited since generation.
- In an edit form the marking is per field. Every field AI Suite can fill carries a notice next to
  the generate button (a page's SEO fields and abstract, a file's title, alternative text and
  description, a file reference's title and alternative text, and the two news fields), and each
  notice ends when that field is rewritten. Correcting an alternative text leaves the notice on a
  title nobody touched.

The *AI content* module splits what it lists into three tabs, each with its own filters: **Pages**
(pages and their content elements), **Files & media** (generated files and their metadata) and
**Records** (everything else: news, and whatever the MCP tools wrote into an installation's own
tables). Within a tab the entries are grouped by where they belong (the page a record lives on, the
folder of a file, or the record it hangs off), and a file names the element it is used on rather than
being nested beneath it.

Two kinds of entry appear in no tab. A file reference stays in the register but out of the list: it
carries the AI-written alternative text and it is how a file is traced to its page, but it is no
record an editor manages. And a record that is part of another one (an accordion item, say) never
gets an entry of its own in the first place: it is recorded against the element it belongs to, which
is also what carries the marking in the frontend. Without all of that, one image generation filled
three rows with almost the same title.

Each tab keeps its filters in the URL, so the list can be shared and the back button works.

It lists live records only. A workspace draft is left out: publishing moves its entry to the live
record, discarding takes it along, and its edit form could not be saved from outside that workspace
anyway. An entry whose record was deleted outright is not listed either: it says nothing an
editor can act on. Those are counted across the whole register and can be removed with the cleanup
button.

Access to the *AI content* module is granted per backend group with
`tx_aisuite_features:enable_provenance_overview`; the route refuses the request without it, not just
the button. *About this AI system* carries no flag on purpose: under Art. 50(1) it is addressed at
whoever works with the system.

### Background Tasks

| Setting | Default | Description |
|---|---|---|
| `maxTasks` | `50` | Maximum number of CLI background tasks handled per `ai-suite:process-tasks` run. |

Background tasks whose results were not applied are deleted on the date the AI Suite Server names for them
(`taskRetentionDays` of the server), failed and pending ones included. The server deletes its copy itself; the AI Suite
stores the date with every status check and deletes its own copy with every `ai-suite:process-tasks` run and when the
TaskEngine is opened. A task the server has named no date for is kept, also when the server keeps its tasks for good.
The TaskEngine shows a clock next to each task's delete button with the deletion date as its tooltip; in the last 14
days the date is shown next to the clock and highlighted.

### Audit

| Setting | Default | Description |
|---|---|---|
| `auditWcagStandard` | `WCAG2AA` | WCAG level for accessibility audits (`WCAG2A`, `WCAG2AA`, `WCAG2AAA`). Steers the HTML_CodeSniffer runner only; the axe runner checks its own rule set. |
| `auditDefaultTextModel` | _(empty)_ | Model identifier for audit analyses (e.g. `Anthropic`). When set, the model selection on the audit form is skipped; empty lets editors choose per run. |

### HTTP Basic Authentication (directory protection)

| Setting | Default | Description |
|---|---|---|
| `basicAuth.enable` | `0` | Send HTTP Basic Auth credentials when AI Suite fetches this site's own frontend pages (for sites behind directory protection). |
| `basicAuth.user` | _(empty)_ | Basic Auth username. |
| `basicAuth.pass` | _(empty)_ | Basic Auth password. |

### Bring your own keys

| Setting | Default | Description |
|---|---|---|
| `openAiApiKey` | _(empty)_ | Your OpenAI API key. |
| `anthropicApiKey` | _(empty)_ | Your Anthropic API key. |
| `googleTranslateApiKey` | _(empty)_ | Your Google Translate API key. |
| `deeplApiKey` | _(empty)_ | Your DeepL API key. |
| `deeplApiMode` | _(off)_ | Use the free DeepL API endpoint instead of the pro endpoint. |
| `midjourneyApiKey` | _(empty)_ | Your Midjourney API key. |
| `midjourneyId` | _(empty)_ | Your Midjourney account ID. |
| `aiModelHubApiKey` | _(empty)_ | Your IONOS AI Model Hub API key (IONOS models, also used for Flux). |
| `mittwaldAiModelHubApiKey` | _(empty)_ | Your Mittwald AI Model Hub API key (Mittwald models). |
| `staanApiKey` | _(empty)_ | Your Staan API key, used for ChEddi's web research on plans that run on your own provider keys. |

### Keys from environment variables

The keys above are stored in plain text in the extension configuration (`settings.php`), and the
group overrides in `be_groups`. To keep them out of both files and their backups, leave the fields
empty and set the values from environment variables in `config/system/additional.php`, which TYPO3
applies on top of `settings.php` on every request:

```php
$GLOBALS['TYPO3_CONF_VARS']['EXTENSIONS']['ai_suite']['aiSuiteApiKey'] = (string)getenv('AI_SUITE_API_KEY');
$GLOBALS['TYPO3_CONF_VARS']['EXTENSIONS']['ai_suite']['openAiApiKey'] = (string)getenv('AI_SUITE_OPENAI_API_KEY');
```

Use the same pattern for every other key; `basicAuth.pass` is nested as
`['ai_suite']['basicAuth']['pass']`. A key set as a group override in
`be_groups` takes precedence for non-admins and is still stored in the database.

### Bring your own model

An admin adds each own model as a record **Own AI model (Bring your own model)** with the list module, either on the root page (page 0) or in a folder:

| Field | Content |
|---|---|
| Title | The name editors see in the model selection |
| Own icon | Optional SVG, PNG or WebP shown next to the model; without one the model shows a plug |
| Booking | One of the endpoints booked on your AI Suite API key, as reported by the AI Suite Server |
| Purpose | Text (text features, vision and ChEddi, as far as the booking includes them) or image generation |
| Model | The model name at the provider (for Azure OpenAI the deployment name, for BusinessGPT the deployment ID) |
| API key | Your key at the provider (for BusinessGPT the client secret of your Microsoft Entra application) |
| API version | Azure OpenAI only |

The base URL of an endpoint is part of the booking and kept on the AI Suite Server, never in the record. A record whose booking has ended or no longer belongs to the API key disappears from every selection. Several records can share one booking, for example two models of the same OpenRouter account. With `forceGdpa = 1`, only bookings marked as GDPR-compliant are offered. The key is stored encrypted in `tx_aisuite_domain_model_byom_model` (sodium, or OpenSSL with AES-256-GCM where sodium is missing; the key for that is derived from the TYPO3 `encryptionKey`), never in plain text, also not in the record history. If the `encryptionKey` changes, stored keys can no longer be read: the model then reports that it cannot be used, and the key has to be entered again. The key goes with every request that uses the model to the AI Suite Server, which calls the endpoint with it. Who may use the models is set with the single model permission `Byom`.

Where the record lives decides where the model is offered:

| Stored on | Offered |
|---|---|
| The root page (page 0) | Everywhere, also where no page is involved |
| A folder inside a site | Only for pages of that site; a nested site keeps its models to itself |
| A folder outside any site | Nowhere |

Where no page is involved, only models on the root page are offered: the file list and the folder-based file workflows, metadata on upload, the AI Suite settings, the setup, the language file translation, the ChEddi chat, the MCP tools that work without a page and the model choice of `ai-suite:execute-workflow` and its Scheduler task; a site model still runs there when its identifier is given with `--model`. A request with a model of another site is refused before it reaches the AI Suite Server, with the message that the model is not available on this site.

An own icon is copied to `typo3temp/assets/ai_suite/byom/` and registered as `tx-aisuite-model-byom-<uid>`, an SVG cleaned with the core's SVG sanitizer first, so a file placed in the storage without the upload is cleaned as well. The list of icons is cached and rebuilt when a model is saved or deleted; after replacing the file itself in the file list, save the model again or flush the caches.

Own models appear wherever an editor picks a model, and also in the settings that fix a model for a feature: `autoTranslateModel` (automatic translation on save), `easyLanguageLibrary` (easy language in the RTE) and `metadataAutogenerateModel` (metadata on upload, vision models only). The AI Suite settings offer each of them as a selection of the models that feature can use; the extension configuration of the core shows a plain field that takes the model identifier (`Byom<uid>`, `ByomVision<uid>` for vision). A configured model that is no longer available stays selected and is marked as not available. Automatic translation still checks the model permission of the editor, so editors need `Byom` for it; easy language and metadata on upload run on the configured model for everyone. Switching the setup to EU-only processing keeps an own model whose booking is GDPR-compliant and replaces any other.

## Backend-group permissions

AI Suite gates access on two independent axes that both apply on every action: **per feature** and **per AI model**. Both are TYPO3 custom permission options set on each backend group (`be_groups`) under the **AI Suite Features** (`tx_aisuite_features`) and **AI Suite Models** (`tx_aisuite_models`) sections. A user needs the feature flag for the action **and** the model flag for the model that action uses.

### Features (`tx_aisuite_features:<flag>`)

| Flag | Unlocks |
|---|---|
| `enable_metadata_generation` | Page and file metadata generation |
| `enable_content_element_generation` | Content element generation in the new content element wizard |
| `enable_pages_generation` | Page-tree generation |
| `enable_news_generation` | News record generation (EXT:news) |
| `enable_image_generation` | AI image generation into FAL |
| `enable_translation` | AI translation options in the page content translation wizard |
| `enable_translation_whole_page` | Translate an entire page at once |
| `enable_translation_sys_file_metadata` | Translate file metadata |
| `enable_auto_translation` | Automatic translation of content elements on save |
| `enable_translation_list_wizard` | Translation wizard in record lists |
| `enable_translation_deepl_sync` | DeepL glossary synchronization |
| `enable_massaction_generation` | WorkflowManager mass actions |
| `enable_background_task_handling` | TaskEngine background-task management |
| `enable_cli_workflow_execution` | The "Generate with AI and auto-fill in background" button in the WorkflowManager (processed by `ai-suite:process-tasks`, needs EXT:scheduler) |
| `enable_rte_aiplugin` | CKEditor AI assistant plugin |
| `enable_rte_aieasylanguageplugin` | CKEditor Easy Language plugin |
| `enable_global_instructions_button` | Manage global instructions |
| `enable_prompt_template_button` | Manage prompt templates |
| `enable_toolbar_stats_item` | Credits toolbar item |
| `enable_global_settings` | Settings area inside the backend module (server address, GDPR mode, keys and basic auth only for admins) |
| `enable_agency` | Agencies area |
| `enable_audit` | All page audits: SEO, accessibility and content audits (Audit module, context menu and MCP audit tools; in ChEddi, `tx_cheddi_features:enable_cheddi_audit` applies instead) |
| `enable_statistics` | Statistics view |
| `enable_provenance_overview` | *AI content* overview, including marking entries as reviewed |

### Models (`tx_aisuite_models:<key>`)

| Key | Model |
|---|---|
| `ChatGPT` | OpenAI (ChatGPT) |
| `Anthropic` | Anthropic / Claude |
| `MittwaldMinistral14B` | Ministral-3-14B-Instruct-2512 (Mittwald) |
| `MittwaldMinistral14BVision` | Ministral-3-14B-Instruct-2512 (Vision, Mittwald) |
| `AiSuiteTextUltimate` | Meta Llama-3.3 (70B-Instruct) |
| `Vision` | Vision (image metadata) |
| `GPTImage` | GPT Image |
| `Midjourney` | Midjourney |
| `Flux` | Flux |
| `Deepl` | DeepL |
| `GoogleTranslate` | Google Translate |
| `Byom` | Every own model added as a [BYOM record](#bring-your-own-model) |

> Flags and keys are registered in `ext_tables.php` (`customPermOptions`); their labels live in `Resources/Private/Language/locallang_tca.xlf` (`aiSuite.permissions.*`). The optional extensions add their own entries to both sections: `ai_suite_mcp` the flags `enable_mcp_access`, `enable_mcp_media_upload` and `enable_mcp_rendered_page_read` (and it relabels `enable_audit` to cover its audit tools). ChEddi keeps its permissions in two lists of its own, *ChEddi Features* and *ChEddi Models*, set independently of the ones above; see the ChEddi README.

## Features in depth

### Metadata generation

Add AI-generated SEO metadata (title, description, abstract, Open Graph and Twitter fields) to pages, and alternative text / title / description to files. Available as **field controls** next to the relevant TCA fields for a single record, and as **bulk operations** through the WorkflowManager / TaskEngine for whole folders or page subtrees. File metadata can be **auto-generated on upload** (`metadataAutogenerate*`), either queued for review in the TaskEngine or saved directly.

Page abstracts are generated from the page's rendered frontend content, fetched from its live frontend URL (workspace 0), also when the editor works in a workspace: the AI never reads a workspace draft. Custom doktypes that do not render meaningful content yield a thin or generic abstract, that is expected behaviour, not a bug. `minPlausiblePageContentLength` only rejects fetched pages shorter than the threshold; it does not make a thin abstract better.

Image metadata works for JPEG, PNG, GIF and WebP. Two PSR-14 events let another extension take in more formats: a listener to `ModifySupportedImageMimeTypesEvent` adds a MIME type (for example `image/avif`), which enables the field controls, the workflows and the upload generation for it; a listener to `BeforeImageSubmissionEvent` replaces the file's bytes before they are sent, for example with a scaled PNG. What goes out has to be JPEG, PNG, GIF or WebP, otherwise the request is refused as an unsupported format.

### Content creation & optimization

Generate full `tt_content` elements from a prompt in the new content element wizard, and rework existing copy in the rich text editor with a free prompt or a prompt template. Generation respects your reusable **prompt templates** and **global instructions** for consistent house style.

### Translation & Easy Language

Translate single records, whole pages, file metadata or list selections. Translation runs through the localization wizard and dedicated list wizards. Highlights:

- **Easy Language** rewrites for accessible content, as a CKEditor plugin (model: `easyLanguageLibrary`).
- **FlexForm field translation** (`translateFlexFormFields`).
- **Link fields** (TCA type `link`, also inside FlexForms): only the link title is translated, the target of the existing link is kept. A title with no stored link to go into is dropped instead of being written as a bare link.
- **DeepL glossary sync** from the AI Suite glossary table, started with the button in the list module (`enable_translation_deepl_sync`).
- **Glossary per site.** A glossary entry applies only to content of the site in whose page tree it is stored, for DeepL and for the text models alike; content outside any site is translated without a glossary. The localization wizard, the automatic translation and the CLI page translation apply it automatically; the page translation workflow offers the glossary of the start page's site, the file translation workflow lets the editor pick a site.
- Decorators over the core `DatabaseRecordList` and over the core's page-localization handler add the AI translation entry points. Which core class that is differs by TYPO3 major. The whole translation surface can be switched off with `disableTranslationFunctionality`.

**Translations are created hidden.** That is TYPO3, not AI Suite: `tt_content` carries
`hideAtCopy` in the core TCA, so `DataHandler` hides every localized record whose source was
visible. Editors have to publish them, or the installation switches it off with
`TCEMAIN.disableHideAtCopy = 1` in page TSconfig. When a translated element looks missing, check
its hidden flag before anything else.

**Elements without translatable text are localized but not sent.** A content element whose header
and bodytext are empty (a slider carrying only images, for instance) has nothing to translate and
costs no credits, but it is still created in the target language so the page stays complete. With
a site language configured as `fallbackType: fallback` a missing element is invisible in the
frontend, which is why this matters. The run also warns, naming the content type: a CType without
its own `types` entry has no translatable field at all and would otherwise wait for a translation
that is never going to arrive.

**Records that could not be written are reported.** If a translation comes back but its target
record cannot be created (a table the page type does not allow, a missing permission), the run
names those records instead of claiming success, as a warning in the backend. The reason is in `var/log/typo3_*.log` under
`No target record for translation` or `Failed to translate content element` (with table and uid),
or `Failed to localize content element` (with the source uid).

### Translation on save

With `enableAutoTranslateOnSave`, a saved content element is translated into all languages of its
site. `autoTranslateMode` decides when the result lands: when the page module is opened (the page
tree shows the status), through `ai-suite:process-tasks`, or synchronously during the save.
With `autoTranslateNewElementsOnly`, only the first save of a new element translates it; saving an
existing element afterwards starts nothing, and the edit form shows the synchronous-mode notice only
for new elements. `autoTranslateMaxElementsPerSave` keeps a bulk edit from starting a large translation run. It needs
`enable_auto_translation` and the permission for the `autoTranslateModel` (in the `cli` mode also
`enable_cli_workflow_execution` and an active Scheduler task for `ai-suite:process-tasks`), only targets languages
the page is already translated into and whose content is not in free mode, and never runs inside a
workspace. In the synchronous mode the edit form says so on submit, so the editor knows why the
save takes longer. A target language that fails or comes back empty is reported per language in
the backend, not only in the log. Writes over the MCP transport do not trigger it, because the
hook only runs inside a backend request.

### Audits

The **Audit** module runs six audit types on a page URL: SEO (on-page checks, Lighthouse, GEO
signals), accessibility against `auditWcagStandard`, question coverage, content gap, topic clusters
and competitors. An audit spends credits like a generation does. Results are stored per page and
language, a newer audit of the same type replaces the older one, results older than 14 days are
discarded automatically, and SEO and accessibility results can be exported as CSV. Audits start
from the module, from the **AI Suite** entry of the page-tree context menu, or through ChEddi or an
MCP client, and always measure the live page, also when the editor is inside a workspace. From a
result, an **AI fix wizard** proposes and applies corrections, and a batch run audits a whole page
subtree with a cost estimate beforehand. Starting an audit ends on a result page that can be reloaded
without running the audit again: a page audit shows its stored result, an audit of an external URL
keeps its result for one day, visible only to the user who ran it. The page module shows a tile with the stored scores of the page, and with
`typo3/cms-dashboard` installed a dashboard widget shows the score distribution.

### Image generation

Generate AI images (GPT Image, Midjourney, Flux) directly into FAL. The result is stored as a real `sys_file` in the configured `mediaStorageFolder` (empty: `ai-images`), ready to reference anywhere. Generation starts from the buttons on image fields of content elements and in the file list.

### Page-tree generation

Generate a complete page tree from a prompt, optionally including page metadata and content inside the new pages. Review the generated structure in the backend module before it is persisted.

### CKEditor plugins

Two RTE plugins ship with the extension: an **AI assistant** (`AiPlugin`) for inline generation / rewriting, and an **Easy Language assistant** (`AiEasyLanguagePlugin`). Both are permission-gated (`enable_rte_aiplugin`, `enable_rte_aieasylanguageplugin`).

### Prompt templates & global instructions

- **Prompt templates**: reusable, editable templates for recurring generation tasks (custom and server-provided).
- **Global instructions**: instructions for selected pages or folders (optionally including their subtree), automatically applied to the prompts generated there, so house style, tone and constraints stay consistent. A **scope** limits an instruction to one generation context (general, metadata, content elements, RTE content editing, the image wizard, translation, the page tree, news records; folder instructions offer general, image wizard, metadata and translation), while `extend_previous_instructions` decides whether it adds to the instructions above it and, for the metadata scope, `override_predefined_prompt` whether it replaces the built-in prompt. A preview tooltip shows the effective combined prompt.
- **Global context**: a global instruction created in the **Global** section of the overview has no page or folder selection; the section sets the context, the form has no field for it. It applies to every page of the site whose page tree it is stored in, and with **Also for files** (on by default) also to every file call (file list, file workflows, file metadata), independent of the site. It is the lowest layer: page and folder instructions follow it, and one with `extend_previous_instructions` switched off replaces it. Its scopes cover both lists, so a global `translation` instruction applies to page and file translations alike.

## Background processing

Long-running jobs (bulk metadata, large translations) do not block the backend. They are split into tasks and processed asynchronously by the **TaskEngine**; results come back as suggestions you review and apply. The **WorkflowManager** is the entry point for starting such mass actions.

### CLI & Scheduler

For fully automated pipelines, AI Suite ships console commands (requires `typo3/cms-scheduler` for scheduled runs; the backend trigger needs the `enable_cli_workflow_execution` permission and only appears while an active Scheduler task runs `ai-suite:process-tasks`):

```bash
# Start an AI Suite workflow (metadata generation or translation) and store tasks for later processing
vendor/bin/typo3 ai-suite:execute-workflow

# Poll the AI server for finished CLI background tasks and persist results
vendor/bin/typo3 ai-suite:process-tasks

# Retry failed CLI background tasks (status: task-error)
vendor/bin/typo3 ai-suite:retry-tasks
```

`ai-suite:execute-workflow` takes every value as an option; options left out are asked for in an interactive shell, while a scheduled run never prompts:
`--type`/`-t` and `--model`/`-m` pick workflow and AI model, `--start-from-pid`, `--depth`,
`--page-type`, `--column`, `--sys-language`, `--show-only-empty` and `--include-hidden` select the
pages for a metadata run, `--source-language`, `--target-language` and `--translation-scope` a
translation, `--directory`, `--depth` (subfolder levels, max 5) and `--show-only-used` a file
metadata run, and `--prompt` replaces the predefined instruction of the selected field. In the Scheduler task form,
`--type`, `--model` and `--column` are dropdowns: model and column only list what fits the chosen
type, and the model falls back to a text field when the AI Suite Server cannot be reached.
`ai-suite:retry-tasks` takes
`--type`/`-t` and `--model`/`-m`, where the model
defaults to the one the failed task used. `ai-suite:process-tasks` takes no options.

Schedule `ai-suite:process-tasks` via the TYPO3 Scheduler or system cron so queued results get persisted automatically. It is also required when `autoTranslateMode = cli`.

## Transparency of AI-generated content (EU AI Act Art. 50)

Two obligations apply to different parties, and mixing them up is the usual source of confusion:

- **AutoDudes is the provider.** Art. 50(2) requires the outputs of a generative system to be marked
  in a machine-readable way. That obligation is ours, not yours.
- **You, running this website, are the deployer.** Art. 50(4) requires a *visible* disclosure for
  deepfakes and for AI-generated text published to inform the public on matters of public interest.
  Whether a given piece of content falls under it depends on the content and on how much editorial
  control a human exercised. The extension gives you the facts, it cannot make that call for you.

**What the extension does today.** Generated images carry an IPTC `DigitalSourceType` of
`trainedAlgorithmicMedia`, written by the AI Suite Server when it creates the image. AI Suite stores
the bytes unchanged, so that marking and a C2PA manifest a provider embedded survive into FAL. Every
generated image is additionally recorded in the provenance register.

Alongside that, AI Suite keeps a **provenance register** (`tx_aisuite_domain_model_provenance`): one
row per record an AI feature wrote, with mode, model, feature, backend user and time. It covers
generated content, page trees and images, page and file metadata, applied audit fixes, translations, results
the TaskEngine applies, and everything written through the MCP server or ChEddi.

**Where you see it in the backend.** Content elements an AI feature wrote carry a badge in the page
module, a generated file says so in its metadata form, and the module entry *About this AI system*
names the provider and both roles under Art. 50. Which models actually ran is a different question,
and the statistics module answers it better: from the usage the AI Suite Server reports, with volume and over time.

**A generated image and the words describing it are two different claims.** The image carries its
own marking in its bytes and is listed in the *AI content* module; the title and alternative text
written for it are text an editor reads and corrects, and they carry their own notice in the form.
Editing the caption does not make the image less AI-generated, and it no longer removes anything
that says so.

**One caveat that is not ours but will bite you.** TYPO3 strips image metadata when it creates
`_processed_` derivatives. If a marking has to survive into the delivered page, reference the
original file or configure your image processor to keep metadata. This applies to every TYPO3
installation, with or without AI Suite.

**Assistive functions are not labelled.** The CKEditor assistant correcting spelling, grammar or
phrasing does not create new content in the sense of Art. 50(2), and is treated as an assistive
function: an accepted suggestion is recorded in the register as `assisted`, but not labelled as
AI-generated. Generating a paragraph from a prompt is a different thing and is covered by the marking
described above.

## Database tables

AI Suite adds the following custom tables (schema in `ext_tables.sql`):

| Table | Purpose |
|---|---|
| `tx_aisuite_domain_model_custom_prompt_template` | User-defined prompt templates |
| `tx_aisuite_domain_model_server_prompt_template` | Server-provided prompt templates |
| `tx_aisuite_domain_model_global_instructions` | Project-wide global instructions |
| `tx_aisuite_domain_model_deepl` | DeepL language / configuration data |
| `tx_aisuite_domain_model_glossar` | Glossary entries, scoped to the site they are stored in (text-model translations and DeepL glossary sync) |
| `tx_aisuite_domain_model_requests` | Request and credit counters shown in the toolbar |
| `tx_aisuite_domain_model_backgroundtask` | TaskEngine background tasks |
| `tx_aisuite_audit_result` | Stored audit results per page, language and audit type |
| `tx_aisuite_domain_model_provenance` | Provenance register of the records an AI feature wrote |
| `tx_aisuite_domain_model_byom_model` | Own models (BYOM) with their booking, model name and provider key |

It also adds columns to `be_groups` for the per-group overrides of the API keys (all but `staanApiKey`), `deeplApiMode` and `mediaStorageFolder`, and `tx_aisuite_onboarding_key`, which marks the user group the setup manages; the permissions themselves are TYPO3 custom permission options.

## MCP server (optional sub-extension)

An optional, separately installed **MCP (Model Context Protocol) server** extension, `ai_suite_mcp` (`autodudes/ai-suite-mcp`), exposes your TYPO3 content and a subset of the AI capabilities (page and file metadata, images, translation, audits) to MCP-compatible clients (Claude Desktop, Claude.ai, ChatGPT, MCP Inspector, …) so a model can drive your TYPO3 backend directly from a chat. Most of its tools run locally and cost nothing; the client's model composes the content. It reuses AI Suite's providers, credit accounting and per-feature / per-model permissions, and adds OAuth 2.1 auth and workspace-aware writes.

The endpoint stays off until `enableMcp` is set. The extension requires the system extensions `workspaces` and `reports`, and it adds the backend-group flags `enable_mcp_access`, `enable_mcp_media_upload` and `enable_mcp_rendered_page_read`.

See the [`ai_suite_mcp` extension on the TYPO3 Extension Repository](https://extensions.typo3.org/extension/ai_suite_mcp) for installation, webserver setup, connector setup and the full tool catalogue.

## ChEddi (optional editor assistant)

<img src="Resources/Public/Icons/cheddi.png" alt="ChEddi" width="64" align="right">

ChEddi (`autodudes/cheddi`, extension key `cheddi`) puts a chat drawer on every backend page. Editors say in plain language what they need, and ChEddi works on the real records through the tools of `ai_suite_mcp`, run inside the backend as the logged-in user and with exactly that user's permissions. Read-only steps run on their own unless they carry a fixed credit cost (the audits), in which case they are confirmed like a write; every write needs a click and a destructive one a second click. By default the changes land in a workspace draft the editor can publish or discard from the drawer.

- **Dependencies:** `ai_suite`, `ai_suite_mcp`, `workspaces`, `reports` and `scheduler`; Composer pulls them in.
- **Access:** the backend-group flag `tx_cheddi_features:enable_cheddi_interface` plus at least one chat model under `tx_cheddi_models` (`OpenAiLuna`, `IonosQwen35`, `IonosQwen38`, `ClaudeHaiku55`, `ClaudeSonnet55`, or `Byom` for own models whose booking includes chat). The experimental web research has its own flag, `tx_cheddi_features:enable_web_research`.
- **AI Suite Server:** every turn goes through the server configured here (`aiSuiteServer`, `aiSuiteApiKey`), also on plans that run on your own keys.
- **Settings:** ChEddi's own settings are prefixed `chat*`. Settings with an `ai_suite_mcp` counterpart inherit it (GDPR mode comes from `ai_suite`), table lists extend the MCP lists, and markup and GDPR settings can only tighten; `chatWriteMode` and `chatLogVerbose` replace the MCP value.

The ChEddi README (`autodudes/cheddi`) covers installation, permissions, web research and configuration.

## Product and security information

User information under the EU Cyber Resilience Act (Regulation (EU) 2024/2847, Annex II).

### Manufacturer and product

- **Manufacturer:** AutoDudes GmbH & Co. KG, Ringstr. 24, 95191 Leupoldsgrün, Germany,
  [service@autodudes.de](mailto:service@autodudes.de), <https://www.autodudes.de>
- **Product:** AI Suite, Composer package `autodudes/ai-suite`, extension key `ai_suite`. The
  installed version is shown in the Extension Manager and in `composer.lock`.
- **Vulnerabilities:** report them to [security@autodudes.de](mailto:security@autodudes.de), see
  [SECURITY.md](SECURITY.md).
- **Support period:** five years of security updates per major, from its first release. The end
  date of each major is listed in [SECURITY.md](SECURITY.md#supported-versions).
- **Software bill of materials:** available on request at security@autodudes.de.

### Intended purpose and security properties

AI Suite lets backend users of a TYPO3 installation generate, translate and check content with AI
models. It runs inside the TYPO3 backend and only for authenticated backend users; every feature and
every AI model is a backend-group permission. All AI requests go over HTTPS to the AI Suite Server
operated by AutoDudes (`aiSuiteServer`), which reaches the AI providers, also with your own keys.

### Risks to know before use

- **API keys** (`aiSuiteApiKey` and the [own provider keys](#bring-your-own-keys)) are stored in
  the TYPO3 extension configuration (`settings.php`) and in `be_groups` for group
  overrides, in plain text. Protect these files and database backups like credentials. Own
  provider keys also leave the installation: they go with every request that uses them to the AI
  Suite Server, which calls the provider with them. The same applies to the keys of
  [own models](#bring-your-own-model), which are stored encrypted in `tx_aisuite_domain_model_byom_model`.
- **Content leaves the installation.** The content a feature works on is sent to the AI Suite Server
  and to the chosen AI provider. Use the [GDPR mode](#gdpr) (`forceGdpa`) and the model permissions
  to limit which providers are used.
- **GDPR mode is off by default** (`forceGdpa = 0`). A group that may use a model of a provider
  outside the EU, such as OpenAI or Anthropic, sends its content there, and `easyLanguageLibrary`
  and `autoTranslateModel` default to `ChatGPT`. Decide on the mode before editors start.
- **Models set in the extension configuration bypass the model permissions.**
  `metadataAutogenerateModel`, `easyLanguageLibrary` and `auditDefaultTextModel` are used for every
  editor who may use the feature, whether their group may use that model or not.
- **AI output is not trusted input.** Generated text and images can be wrong or unsuitable; review
  them before publishing.
- **Logs can hold content.** See [GDPR](#gdpr) for `zend.exception_ignore_args` in production.

### Secure use

- Grant the AI Suite permissions only to the backend groups that need them. With
  `enable_global_settings`, a non-admin can change the module settings, but not `aiSuiteServer`,
  `forceGdpa`, the API keys or the HTTP basic authentication: those are shown read-only and can
  only be changed by administrators. An administrator who changes them is asked for the password
  again (TYPO3 sudo mode, valid for 15 minutes), so a taken-over session cannot send the keys to
  another server.
- Keep `aiSuiteServer` on the default unless AutoDudes gives you another address; it has to use
  HTTPS.
- To keep content with EU providers, set `forceGdpa = 1` and switch `easyLanguageLibrary` and
  `autoTranslateModel` to an EU model, for example `AiSuiteTextUltimate` and
  `MittwaldMinistral14B`. A feature still set to another model is refused by the AI Suite Server.
- Schedule `ai-suite:process-tasks` only if you use background or CLI workflows.

### Updates

Security fixes are released as regular versions of each supported major. Install them with
`composer update autodudes/ai-suite` or through the Extension Manager, then run **Admin Tools →
Maintenance → Analyze Database Structure** and flush the caches. AI Suite never installs updates by
itself, so there is no automatic update to switch off.

When the AI Suite Server knows of a vulnerability in an installed version of AI Suite, AI Suite MCP,
ChEddi or AI Suite Transparency, admins see it in **System → Reports** (*AI Suite security updates*)
and in the system information menu of the toolbar, with the advisory and the first fixed version.
For this, every request to the server carries the installed versions of these four extensions, and
the report and the toolbar ask the server at most once a day, as soon as an AI Suite API key is set
and even if no AI feature is used. That request carries the site's domain, a hashed instance
identifier and the installed versions, no content. For a critical vulnerability the
server can refuse requests from affected versions until the update is installed; the error message
names the update.

AI Suite depends on the TYPO3 Core and on packages that Composer installs alongside it. Their
security fixes come from the TYPO3 Security Team and the package maintainers, not from AutoDudes:
follow the [TYPO3 security advisories](https://typo3.org/help/security-advisories) and keep TYPO3 on
the latest patch level of your major (`composer update "typo3/*"`). For TYPO3 12, Core security
fixes from 12.4.46 on require TYPO3 Extended Long Term Support (ELTS). The minimum versions in
`composer.json` are technical requirements, not a statement that older patch levels are safe.

### Decommissioning

1. Remove the Scheduler tasks that run `ai-suite:*` commands.
2. Uninstall the extension (`composer remove autodudes/ai-suite`, or deactivate and delete it in the
   Extension Manager). Remove AI Suite MCP, ChEddi and AI Suite Transparency first if they are
   installed.
3. Run **Analyze Database Structure** twice: the first run renames the
   [AI Suite tables](#database-tables) and the `be_groups` columns to `zzz_deleted_…`, the second
   drops them. This deletes the stored group keys, prompts, glossaries, global instructions, own
   models with their keys, background tasks, audit results and the provenance register. Delete
   `typo3temp/assets/ai_suite/` as well, which holds the copied icons of own models.
4. Delete the `ai_suite` entry under `EXTENSIONS` in `settings.php`, which still holds the API keys
   after the uninstall.
5. Content AI Suite wrote into your records and files (metadata, translations, generated images in
   `mediaStorageFolder`) is your content and stays.
6. Cancel the AI Suite subscription; data stored on the AI Suite Server is deleted under the
   retention periods of the data processing agreement, or on request at service@autodudes.de.

## Documentation

Official documentation: <https://www.autodudes.de/en/documentation/ai-suite/introduction>

## Feedback

We actively develop AI Suite and would love your feedback, especially from real editorial workflows:

- 🐛 **Bugs / regressions** [open an issue](https://github.com/autodudesde/ai-suite/issues).
- 💡 **Feature ideas** tell us what the AI should have been able to do.
- 🔒 **Security findings** please contact us directly rather than opening a public issue.

The fastest way to reach us is the [#ai-suite channel on TYPO3 Slack](https://typo3.slack.com/archives/C05QAN1KNVD). You can also reach us at [service@autodudes.de](mailto:service@autodudes.de).

## License

GPL-2.0-or-later
