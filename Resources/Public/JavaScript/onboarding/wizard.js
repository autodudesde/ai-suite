import DocumentService from "@typo3/core/document-service.js";

class OnboardingWizard {
    constructor() {
        DocumentService.ready().then(() => this.init());
    }

    init() {
        this.form = document.getElementById('aiSuiteOnboardingForm');
        if (!this.form) {
            return;
        }
        this.conditional = Array.from(this.form.querySelectorAll('[data-visible-when]')).filter((element) => '' !== element.dataset.visibleWhen);
        this.form.addEventListener('change', () => {
            this.updateVisibility();
            this.updateCounts();
        });
        this.form.querySelectorAll('[data-check-all]').forEach((button) => {
            button.addEventListener('click', () => {
                const checked = '1' === button.dataset.checkAll;
                button.closest('[data-checklist]').querySelectorAll('input[type="checkbox"]:not(:disabled)').forEach((checkbox) => {
                    checkbox.checked = checked;
                });
                this.updateCounts();
            });
        });
        this.updateVisibility();
        this.updateCounts();
    }

    updateCounts() {
        this.form.querySelectorAll('[data-checklist]').forEach((checklist) => {
            const counter = checklist.querySelector('[data-count]');
            if (!counter) {
                return;
            }
            const boxes = checklist.querySelectorAll('input[type="checkbox"]:not(:disabled)');
            const checked = checklist.querySelectorAll('input[type="checkbox"]:not(:disabled):checked');
            counter.textContent = `${checked.length}/${boxes.length}`;
        });
    }

    currentValue(name) {
        const checkbox = this.form.querySelector(`input[type="checkbox"][name="values[${name}]"]`);
        if (checkbox) {
            return checkbox.checked ? checkbox.value : '0';
        }
        const field = this.form.querySelector(`input[type="radio"][name="values[${name}]"]:checked, select[name="values[${name}]"]`);

        return field ? field.value : '';
    }

    updateVisibility() {
        this.conditional.forEach((element) => {
            const visible = element.dataset.visibleWhen.split(' ').every((condition) => {
                const [name, value] = condition.split('=');

                return this.currentValue(name) === value;
            });
            element.hidden = !visible;
        });
        this.form.querySelectorAll('.aisuite-onboarding-advanced').forEach((details) => {
            const questions = Array.from(details.querySelectorAll('[data-question]'));
            details.hidden = questions.length > 0 && questions.every((question) => question.hidden);
        });
    }
}

export default new OnboardingWizard();
