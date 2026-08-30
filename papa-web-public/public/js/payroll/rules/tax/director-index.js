(function() {
    const tabs = Array.from(document.querySelectorAll('.approval-tab'));
    const panels = Array.from(document.querySelectorAll('.tab-panel'));

    if (!tabs.length || !panels.length) {
        return;
    }

    const STORAGE_KEY = 'directorTaxActivePanel';

    function activatePanel(targetId, persistState = true) {
        const targetPanel = document.getElementById(targetId);
        if (!targetPanel) {
            return false;
        }

        tabs.forEach(function(tab) {
            tab.classList.toggle('active', tab.dataset.target === targetId);
        });

        panels.forEach(function(panel) {
            panel.classList.toggle('active', panel.id === targetId);
        });

        if (persistState) {
            try {
                window.localStorage.setItem(STORAGE_KEY, targetId);
            } catch (error) {
                // Ignore storage failure (private mode / blocked storage).
            }
        }

        if (window.history && typeof window.history.replaceState === 'function') {
            window.history.replaceState(null, '', '#' + targetId);
        }

        return true;
    }

    function getInitialPanel() {
        const hashTarget = (window.location.hash || '').replace('#', '').trim();
        const isHashValid = hashTarget && panels.some(function(panel) {
            return panel.id === hashTarget;
        });
        if (isHashValid) {
            return hashTarget;
        }

        try {
            const savedTarget = (window.localStorage.getItem(STORAGE_KEY) || '').trim();
            const isSavedValid = savedTarget && panels.some(function(panel) {
                return panel.id === savedTarget;
            });
            if (isSavedValid) {
                return savedTarget;
            }
        } catch (error) {
            // Ignore storage failure and continue fallback.
        }

        const activeTab = tabs.find(function(tab) {
            return tab.classList.contains('active');
        });
        if (activeTab && activeTab.dataset.target) {
            return activeTab.dataset.target;
        }

        return tabs[0].dataset.target || panels[0].id;
    }

    const initialPanel = getInitialPanel();
    activatePanel(initialPanel, false);

    tabs.forEach(function(tab) {
        tab.addEventListener('click', function() {
            if (!tab.dataset.target) {
                return;
            }
            activatePanel(tab.dataset.target, true);
        });
    });
})();
