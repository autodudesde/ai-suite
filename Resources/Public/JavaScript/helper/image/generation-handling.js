import Notification from "@typo3/backend/notification.js";
import Severity from "@typo3/backend/severity.js";
import Modal from "@typo3/backend/modal.js";
import General from "@autodudes/ai-suite/helper/general.js";
import GlobalInstructions from "@autodudes/ai-suite/helper/global-instructions.js";
import LibrarySelection from "@autodudes/ai-suite/helper/library-selection.js";
import PromptTemplate from "@autodudes/ai-suite/helper/prompt-template.js";

class GenerationHandling {
    showGeneralImageSettingsModal(data, scope = '') {
        const slideOneUrl = new URL(TYPO3.settings.ajaxUrls['aisuite_image_generation_slide_one'], window.location.origin);
        if (scope !== 'FileList' && General.isUsable(data.pageId)) {
            slideOneUrl.searchParams.set('pageId', String(parseInt(data.pageId, 10) || 0));
        }
        Modal.advanced(
            {
                type: Modal.types.ajax,
                size: Modal.sizes.large,
                title: TYPO3.lang['aiSuite.module.modal.generalImageGenerationSettings'],
                content: slideOneUrl.toString(),
                severity: Severity.notice,
                ajaxCallback: (currentModal) => {
                    this.addAdditionalImageGenerationSettingsHandling(currentModal);
                    PromptTemplate.bindInContainer(currentModal.querySelector('#wizardSlideOne'), 'textarea#imageGenerationPrompt');
                    if(General.isUsable(data.imagePrompt)) {
                        let cleanedPrompt = data.imagePrompt.replace(/\s--[a-zA-Z]+\s[^\s-]+/g, '').trim();
                        currentModal.querySelector('.panel-body textarea#imageGenerationPrompt').value = cleanedPrompt;
                    }
                    currentModal.querySelector('.panel-body #languageSelection').style.display = 'none';
                    this.addGenerateImageButton(currentModal, data, scope);
                    const globalInstructionData = {
                        context: scope === 'FileList' ? 'files' : 'pages',
                        scope: 'imageWizard',
                        pageId: data.pageId ?? 0,
                        targetFolder: data.targetFolder ?? ''
                    }
                    GlobalInstructions.fetchGlobalInstructions(globalInstructionData, currentModal);
                }
            }
        );
    }
    addGenerateImageButton(
        modal,
        data,
        scope
    ) {
        let self = this;
        let aiSuiteGenerateImageButton = modal.querySelector('.panel-body button#aiSuiteGenerateImageBtn');
        LibrarySelection.initialize(modal, ['.panel-body button#aiSuiteGenerateImageBtn']);

        aiSuiteGenerateImageButton.addEventListener('click', async function (ev) {
            if (aiSuiteGenerateImageButton.dataset.aiWizardOpening === '1') {
                return;
            }
            aiSuiteGenerateImageButton.dataset.aiWizardOpening = '1';
            let enteredPrompt = modal.querySelector('.panel-body textarea#imageGenerationPrompt').value ?? '';
            let imageAiModel = modal.querySelector('.panel-body input[name="libraries[imageGenerationLibrary]"]:checked').value ?? '';

            try {
                if (enteredPrompt.length < 10) {
                    Notification.warning(TYPO3.lang['aiSuite.module.modal.enteredPromptTitle'], TYPO3.lang['aiSuite.module.modal.enteredPromptMessage'], 8);
                } else {
                    let additionalImageSettings = self.getAdditionalImageSettings(imageAiModel, modal);
                    enteredPrompt += additionalImageSettings;
                    data.uuid = ev.target.getAttribute('data-uuid');
                    data.imagePrompt = enteredPrompt;
                    data.imageAiModel = imageAiModel;
                    if (scope === 'FileList') {
                        data.langIsoCode = modal.querySelector('.panel-body #languageSelection select')?.value ?? '';
                    }
                    const previousModal = Modal.currentModal;
                    if (previousModal) {
                        await new Promise(resolve => {
                            previousModal.addEventListener('typo3-modal-hidden', resolve, { once: true });
                            Modal.dismiss();
                        });
                    } else {
                        Modal.dismiss();
                    }
                    if (scope === 'ContentElement') {
                        if (data.imageAiModel === 'GPTImage' || data.imageAiModel.startsWith('ByomImage')) {
                            const GptImageContentElement = (await import('./wizards/gpt-image-content-element.js')).default
                            GptImageContentElement.addImageGenerationWizard(data);
                        } else if (data.imageAiModel === 'Flux') {
                            const FluxContentElement = (await import('./wizards/flux-content-element.js')).default
                            FluxContentElement.addImageGenerationWizard(data);
                        } else if (data.imageAiModel === 'Midjourney') {
                            const MidjourneyContentElement = (await import('./wizards/midjourney-content-element.js')).default
                            MidjourneyContentElement.addImageGenerationWizard(data);
                        }
                    } else if(scope === 'FileList') {
                        if (data.imageAiModel === 'GPTImage' || data.imageAiModel.startsWith('ByomImage')) {
                            const GptImageFileList = (await import('./wizards/gpt-image.js')).default
                            GptImageFileList.addImageGenerationWizard(data, true);
                        } else if (data.imageAiModel === 'Flux') {
                            const FluxFileList = (await import('./wizards/flux.js')).default
                            FluxFileList.addImageGenerationWizard(data, true);
                        } else if (data.imageAiModel === 'Midjourney') {
                            const MidjourneyFileList = (await import('./wizards/midjourney.js')).default
                            MidjourneyFileList.addImageGenerationWizard(data, true);
                        }
                    } else {
                        if (data.imageAiModel === 'GPTImage' || data.imageAiModel.startsWith('ByomImage')) {
                            const GptImage = (await import('./wizards/gpt-image.js')).default
                            GptImage.addImageGenerationWizard(data);
                        } else if (data.imageAiModel === 'Flux') {
                            const Flux = (await import('./wizards/flux.js')).default
                            Flux.addImageGenerationWizard(data);
                        } else if (data.imageAiModel === 'Midjourney') {
                            const Midjourney = (await import('./wizards/midjourney.js')).default
                            Midjourney.addImageGenerationWizard(data);
                        }
                    }
                }
            } catch (error) {
                console.log(error);
                if (error.message === 'Invalid URL for --sref parameter') {
                    Notification.warning(
                        TYPO3.lang['aiSuite.notification.invalidUrlTitle'],
                        TYPO3.lang['aiSuite.notification.invalidUrlMessage'],
                        8
                    );
                }
            } finally {
                setTimeout(() => { aiSuiteGenerateImageButton.dataset.aiWizardOpening = '0'; }, 0);
            }
        });
    }
    addAdditionalImageGenerationSettingsHandling(modal = null) {
        const selector = modal === null ? document : modal;
        const prefix = modal === null ? '' : '.panel-body ';

        const imageGenerationLibraries = selector.querySelectorAll(`${prefix}.image-generation-library input[name="libraries[imageGenerationLibrary]"]`);
        const imageSettingsMidjourney = selector.querySelector(`${prefix}.image-settings-midjourney`);

        imageGenerationLibraries.forEach(function(element) {
            element.addEventListener('click', function(event) {
                if(event.target.value === 'Midjourney') {
                    imageSettingsMidjourney.style.display = 'block';
                } else {
                    imageSettingsMidjourney.style.display = 'none';
                }
            });
        });
    }
    getAdditionalImageSettings(imageAiModel, modal = null) {
        let additionalSettings = '';
        if(imageAiModel === 'Midjourney') {
            const selector = modal === null ? document : modal;
            const prefix = modal === null ? '' : '.panel-body ';

            const imageSettingsMidjourneySelect = selector.querySelectorAll(`${prefix}.image-settings-midjourney select`);
            const imageSettingsMidjourneyInputText = selector.querySelectorAll(`${prefix}.image-settings-midjourney input[type="text"]`);
            imageSettingsMidjourneySelect.forEach(function(settingsElement) {
                let prefix = settingsElement.getAttribute('data-prefix');
                let value = settingsElement.value;
                additionalSettings += ' ' + prefix + ' ' + value;
            });
            imageSettingsMidjourneyInputText.forEach(function(settingsElement) {
                let prefix = settingsElement.getAttribute('data-prefix');
                let value = settingsElement.value;
                if(prefix === '--no' && value.trim() !== '') {
                    value = value.replace(' ', ', ');
                }
                if(prefix === '--sref' && value.trim() !== '') {
                    let isValidUrl;
                    try {
                        const url = new URL(value);
                        isValidUrl = url.protocol === 'http:' || url.protocol === 'https:';
                    } catch (e) {
                        isValidUrl = false;
                    }
                    if(!isValidUrl) {
                        throw new Error('Invalid URL for --sref parameter');
                    }
                }
                value = value.trim();
                if(value !== '') {
                    additionalSettings += ' ' + prefix + ' ' + value;
                }
            });
        }
        return additionalSettings;
    }
}

export default new GenerationHandling();
