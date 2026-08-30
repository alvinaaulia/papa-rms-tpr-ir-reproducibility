function switchApprovalPanel(panelId) {
            const tabs = document.querySelectorAll('.approval-tab');
            const panels = document.querySelectorAll('.tab-panel');

            tabs.forEach((tab) => {
                const isTarget = tab.getAttribute('data-panel-target') === panelId;
                tab.classList.toggle('active', isTarget);
                tab.setAttribute('aria-selected', isTarget ? 'true' : 'false');
            });

            panels.forEach((panel) => {
                panel.classList.toggle('active', panel.id === panelId);
            });
        }

        document.addEventListener('DOMContentLoaded', function() {
            switchApprovalPanel('rulesPanel');

            document.querySelectorAll('.approval-tab').forEach((tab) => {
                tab.addEventListener('click', function() {
                    switchApprovalPanel(this.getAttribute('data-panel-target'));
                });
            });
        });
