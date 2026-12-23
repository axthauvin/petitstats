// Storage step of the onboarding: pick SQLite or a database server, then configure it.
(() => {
    const form = document.getElementById('databaseOnboardingForm');
    const choiceStage = document.getElementById('storageChoiceStage');
    const configStage = document.getElementById('storageConfigStage');
    const button = document.getElementById('storageChoiceContinue');
    const storage = form.querySelectorAll('input[name="storage"]');
    const remoteDriver = document.getElementById('remoteDriver');
    const databaseDriver = document.getElementById('databaseDriver');
    const setChoice = () => {
        const remote = [...storage].some((radio) => radio.checked && radio.value === 'remote');
        databaseDriver.value = remote ? remoteDriver.value : 'sqlite';
        button.textContent = remote ? 'Continue' : 'Continue with SQLite';
    };
    const showStage = (stage) => {
        choiceStage.hidden = stage !== 'choice';
        configStage.hidden = stage !== 'config';
        configStage.querySelectorAll('input, select').forEach((field) => field.disabled = stage !== 'config');
    };
    storage.forEach((radio) => radio.addEventListener('change', setChoice));
    remoteDriver.addEventListener('change', () => databaseDriver.value = remoteDriver.value);
    button.addEventListener('click', () => {
        if (databaseDriver.value === 'sqlite') form.requestSubmit();
        else {
            showStage('config');
            configStage.querySelector('input').focus();
        }
    });
    // From the server form, Back returns to the choice rather than to the previous step.
    document.getElementById('backLink').addEventListener('click', (event) => {
        if (configStage.hidden) return;
        event.preventDefault();
        showStage('choice');
    });
    remoteDriver.value = databaseDriver.value === 'mariadb' ? 'mariadb' : 'mysql';
    setChoice();
    showStage(form.dataset.initialStage);
})();
