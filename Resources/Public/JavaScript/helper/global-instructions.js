import General from "@autodudes/ai-suite/helper/general.js";
import Ajax from "@autodudes/ai-suite/helper/ajax.js";

class GlobalInstructions {

    async fetchGlobalInstructions(data, modal = null) {
        const self = this;
        let res = await Ajax.sendAjaxRequest('aisuite_globalinstruction_preview', data);
        const context = modal ? modal : document;
        let globalInstructionWrapper = context.querySelector('.global-instruction-wrapper');
        if (General.isUsable(res) && General.isUsable(globalInstructionWrapper)) {
            globalInstructionWrapper.innerHTML = res.output;
            const tooltipButtons = context.querySelectorAll('.global-instruction-tooltip');
            tooltipButtons.forEach(button => {
                const globalInstructions = button.dataset.globalInstructions;
                const promptContentFunction = () => self.createPromptContent(button, context);
                self.initializeTooltipForElement(button, globalInstructions, promptContentFunction, context);
            });
        } else {
            console.error('Error');
        }
    }

    async fetchGlobalInstructionsMultiStepWizard(data, modal) {
        const self = this;
        let res = await Ajax.sendAjaxRequest('aisuite_globalinstruction_preview', data);
        let globalInstructionWrapper = modal.find('.global-instruction-wrapper');
        if (General.isUsable(res) && globalInstructionWrapper.length > 0) {
            globalInstructionWrapper.html(res.output);
            const tooltipButtons = modal.find('.global-instruction-tooltip');
            tooltipButtons.each(function(index, button) {
                const globalInstructions = button.dataset.globalInstructions;
                const promptContentFunction = () => self.createPromptContentMultiStepWizard(button, modal);
                self.initializeTooltipForElementMultiStepWizard(button, globalInstructions, promptContentFunction, modal);
            });
        } else {
            console.error('Error');
        }
    }


    hideTimeout = null;
    boundElements = new WeakSet();

    cancelHide() {
        clearTimeout(this.hideTimeout);
        this.hideTimeout = null;
    }

    scheduleHide(hide) {
        this.cancelHide();
        this.hideTimeout = setTimeout(hide, 100);
    }

    initializeTooltipForElement(element, globalInstructions, getPromptContent, context = document, getBounds = null) {
        if (this.boundElements.has(element)) {
            return;
        }
        this.boundElements.add(element);
        const hide = () => this.hideGlobalInstructionTooltip(context);

        element.addEventListener('mouseenter', () => {
            this.cancelHide();
            const promptContent = typeof getPromptContent === 'function' ? getPromptContent(element) : getPromptContent;
            this.showGlobalInstructionTooltip(globalInstructions, promptContent, element, () => {
                const tooltip = context.querySelector('.ai-suite-global-instruction-tooltip');
                if (tooltip) {
                    tooltip.addEventListener('mouseenter', () => this.cancelHide());
                    tooltip.addEventListener('mouseleave', () => this.scheduleHide(hide));
                }
            }, context, getBounds?.() ?? null);
        });

        element.addEventListener('mouseleave', () => this.scheduleHide(hide));
    }

    initializeTooltipForElementMultiStepWizard(element, globalInstructions, getPromptContent, modal) {
        if (this.boundElements.has(element)) {
            return;
        }
        this.boundElements.add(element);
        const hide = () => this.hideGlobalInstructionTooltipMultiStepWizard(modal);

        element.addEventListener('mouseenter', () => {
            this.cancelHide();
            const promptContent = typeof getPromptContent === 'function' ? getPromptContent(element) : getPromptContent;
            this.showGlobalInstructionTooltipMultiStepWizard(globalInstructions, promptContent, element, () => {
                const tooltip = modal.find('.ai-suite-global-instruction-tooltip');
                if (tooltip.length > 0) {
                    tooltip.on('mouseenter', () => this.cancelHide());
                    tooltip.on('mouseleave', () => this.scheduleHide(hide));
                }
            }, modal);
        });

        element.addEventListener('mouseleave', () => this.scheduleHide(hide));
    }

    hideGlobalInstructionTooltip(context = document) {
        const existingTooltip = context.querySelector('.ai-suite-global-instruction-tooltip');
        if (existingTooltip) {
            existingTooltip.remove();
        }
    }

    hideGlobalInstructionTooltipMultiStepWizard(modal) {
        const existingTooltip = modal.find('.ai-suite-global-instruction-tooltip');
        if (existingTooltip.length > 0) {
            existingTooltip.remove();
        }
    }

    showGlobalInstructionTooltip(globalInstructions, textareaContent, buttonElement = null, callback = null, context = document, bounds = null) {
        this.hideGlobalInstructionTooltip(context);

        const tooltip = this.createTooltip(buttonElement, bounds);
        tooltip.innerHTML = this.generateTooltipContent(globalInstructions, textareaContent);

        const targetElement = context === document ? document.body : (context.querySelector('dialog') ?? context);
        targetElement.appendChild(tooltip);
        callback?.();
    }

    showGlobalInstructionTooltipMultiStepWizard(globalInstructions, textareaContent, buttonElement = null, callback = null, modal) {
        this.hideGlobalInstructionTooltipMultiStepWizard(modal);

        const tooltip = this.createTooltip(buttonElement);
        tooltip.innerHTML = this.generateTooltipContent(globalInstructions, textareaContent);

        const modalDialog = modal[0]?.querySelector('dialog');
        if (modalDialog) {
            modalDialog.appendChild(tooltip);
        } else {
            modal.append(tooltip);
        }
        callback?.();
    }

    createTooltip(buttonElement, bounds = null) {
        const tooltip = document.createElement('div');
        tooltip.className = 'ai-suite-global-instruction-tooltip';

        const positioning = this.calculateTooltipPosition(buttonElement, bounds);
        tooltip.style.cssText = `
            ${positioning}
            background: var(--typo3-component-bg, #fff);
            color: var(--typo3-component-color, #000);
            border: 1px solid var(--typo3-component-border-color, #ccc);
            box-shadow: 0 4px 12px rgba(0, 0, 0, 0.15);
            border-radius: 4px;
            padding: 20px;
            overflow-y: auto;
            z-index: 10000;
        `;

        return tooltip;
    }

    /**
     * @param {{top: number, bottom: number}|null} bounds
     */
    calculateTooltipPosition(buttonElement, bounds = null) {
        if (!buttonElement) {
            return `position: fixed; top: 50%; left: 50%; transform: translate(-50%, -50%);`;
        }

        const { left, top, bottom } = buttonElement.getBoundingClientRect();
        const margin = 10;
        const gap = 4;
        const tooltipWidth = Math.min(500, window.innerWidth - 2 * margin);
        const tooltipMaxHeight = 400;

        const tooltipLeft = Math.max(margin, Math.min(left, window.innerWidth - tooltipWidth - margin));
        const upperEdge = Math.max(margin, bounds?.top ?? margin);
        const lowerEdge = Math.min(window.innerHeight - margin, bounds?.bottom ?? window.innerHeight);
        const spaceBelow = lowerEdge - bottom - gap;
        const spaceAbove = top - gap - upperEdge;
        const horizontal = `position: fixed; left: ${tooltipLeft}px; width: ${tooltipWidth}px;`;

        if (spaceBelow >= tooltipMaxHeight || spaceBelow >= spaceAbove) {
            return `${horizontal} top: ${bottom + gap}px; max-height: ${Math.min(tooltipMaxHeight, spaceBelow)}px;`;
        }

        return `${horizontal} bottom: ${window.innerHeight - top + gap}px; max-height: ${Math.min(tooltipMaxHeight, spaceAbove)}px;`;
    }

    generateTooltipContent(globalInstructions, textareaContent) {
        const sections = [
            '<div class="form-group">',
            '<div style="display: flex; justify-content: space-between; align-items: center; margin-bottom: 15px;">',
            '<h3 style="margin: 0;">' + this.escapeHtml(TYPO3.lang['aiSuite.globalInstructions.previewTitle'] ?? 'Global instructions preview') + '</h3>',
            '</div>'
        ];

        if (globalInstructions) {
            sections.push('<h4>' + this.escapeHtml(TYPO3.lang['aiSuite.globalInstructions.previewInstructions'] ?? 'Global instructions:') + '</h4>');
            sections.push(this.createBlock(globalInstructions, true));
        }

        if (textareaContent) {
            sections.push('<h4>' + this.escapeHtml(TYPO3.lang['aiSuite.globalInstructions.previewPrompt'] ?? 'Current prompt:') + '</h4>');
            sections.push(this.createBlock(textareaContent, false));
        }

        sections.push('</div>');
        return sections.join('');
    }

    createBlock(content, hasMarginBottom) {
        const marginStyle = hasMarginBottom ? ' margin-bottom: 15px;' : '';
        const blockStyle = `background: var(--typo3-surface-container-high, #f8f9fa); border: 1px solid var(--typo3-component-border-color, #dee2e6); color: var(--typo3-component-color, #000); border-radius: 4px; padding: 12px;${marginStyle}`;
        return `<div style="${blockStyle}"><pre style="white-space: pre-wrap; word-wrap: break-word; margin: 0; font-family: monospace;">${this.escapeHtml(content)}</pre></div>`;
    }

    initializeAllTooltips() {
        const self = this;
        const tooltipButtons = document.querySelectorAll('.global-instruction-tooltip');
        tooltipButtons.forEach(button => {
            const globalInstructions = button.dataset.globalInstructions;
            const promptContentFunction = () => self.createPromptContent(button);
            self.initializeTooltipForElement(button, globalInstructions, promptContentFunction);
        });
    }
    createPromptContent(button, context = document) {
        const formGroup = button.closest('.form-group, .ai-suite-custom-prompt');
        const textarea = formGroup ? formGroup.querySelector('textarea') : context.querySelector('textarea');
        return textarea ? textarea.value : '';
    }

    createPromptContentMultiStepWizard(button, modal) {
        const formGroup = button.closest('.form-group, .ai-suite-custom-prompt');
        let textarea;

        if (formGroup) {
            textarea = formGroup.querySelector('textarea');
        } else {
            textarea = modal.find('textarea')[0];
        }

        return textarea ? textarea.value : '';
    }

    escapeHtml(text) {
        const div = document.createElement('div');
        div.textContent = text;
        return div.innerHTML;
    }

    metadataTooltipEventDelegation() {
        const self = this;
        const ajaxContainer = document.querySelector('#resultsToExecute');
        if (ajaxContainer){
            ajaxContainer.addEventListener('mouseenter', function(ev) {
                if(ev && ev.target && ev.target.classList && ev.target.classList.contains('global-instruction-tooltip')) {
                    const globalInstructions = ev.target.dataset.globalInstructions;
                    const promptContentFunction = () => self.createPromptContent(ev.target, ajaxContainer);
                    self.initializeTooltipForElement(ev.target, globalInstructions, promptContentFunction, ajaxContainer);
                }
            }, true);
        }
    }
}

export default new GlobalInstructions();
