(() => {
    let sidebar = document.getElementById('adminSidebar') || document.querySelector('.admin-sidebar');
    let toggle = document.getElementById('mobileMenu');
    let overlay = document.getElementById('sidebarOverlay');
    if (!overlay && sidebar) {
        overlay = document.createElement('div');
        overlay.id = 'sidebarOverlay';
        overlay.className = 'sidebar-overlay';
        sidebar.parentNode.insertBefore(overlay, sidebar);
    }
    if (!toggle && sidebar) {
        toggle = document.createElement('button');
        toggle.id = 'mobileMenu';
        toggle.className = 'mobile-menu';
        toggle.type = 'button';
        toggle.setAttribute('aria-label', 'Open navigation');
        toggle.setAttribute('aria-expanded', 'false');
        toggle.textContent = '☰';
        const topbarLeft = sidebar.parentNode.querySelector('.topbar-left');
        if (topbarLeft) topbarLeft.prepend(toggle);
    }

    if (sidebar && toggle && overlay) {

        const closeMenu = () => {
            sidebar.classList.remove('open');
            overlay.classList.remove('show');
            toggle.setAttribute('aria-expanded', 'false');
            document.body.classList.remove('menu-open');
        };

        toggle.addEventListener('click', () => {
            const isOpen = sidebar.classList.toggle('open');
            overlay.classList.toggle('show', isOpen);
            toggle.setAttribute('aria-expanded', String(isOpen));
            document.body.classList.toggle('menu-open', isOpen);
        });

        overlay.addEventListener('click', closeMenu);
        sidebar.querySelectorAll('a[href^="#"]').forEach(link => {
            link.addEventListener('click', () => {
                sidebar.querySelectorAll('.nav-link').forEach(item => item.classList.remove('active'));
                if (link.classList.contains('nav-link')) link.classList.add('active');
                closeMenu();
            });
        });

        document.addEventListener('keydown', event => {
            if (event.key === 'Escape') closeMenu();
        });
    }

    const logoutModal = document.getElementById('logoutModal');
    const complaintModal = document.getElementById('complaintDetailModal');

    if (complaintModal) {
        const closeComplaintModal = () => {
            complaintModal.classList.remove('show');
            stopAdminChatPolling();
        };

        document.querySelectorAll('.complaint-row').forEach(row => {
            row.addEventListener('click', event => {
                if (event.target.closest('.status-form')) return;
                document.getElementById('complaintDetailTitle').textContent = row.dataset.subject;
                document.getElementById('complaintDetailReference').textContent = 'Reference: ' + row.dataset.reference;
                document.getElementById('complaintDetailSubmitter').textContent = row.dataset.submittedBy;
                document.getElementById('complaintDetailUsername').textContent = row.dataset.username || 'Not available';
                document.getElementById('complaintDetailCategory').textContent = row.dataset.category;
                document.getElementById('complaintDetailDepartment').textContent = row.dataset.department;
                document.getElementById('complaintDetailDate').textContent = row.dataset.date;
                document.getElementById('complaintDetailStatus').textContent = row.dataset.status;
                document.getElementById('complaintDetailDescription').textContent = row.dataset.description;
                document.getElementById('adminComplaintMessageId').value = row.dataset.id;
                complaintModal.classList.add('show');
                loadAdminComplaintMessages(row.dataset.id);
                startAdminChatPolling(row.dataset.id);
                loadAdminComplaintAttachments(row.dataset.id);
            });
        });

        complaintModal.querySelector('.complaint-detail-close').addEventListener('click', closeComplaintModal);
        complaintModal.addEventListener('click', event => {
            if (event.target === complaintModal) closeComplaintModal();
        });
    }

    document.querySelectorAll('[data-toggle-target]').forEach(button => {
        const panel = document.getElementById(button.dataset.toggleTarget);
        if (!panel) return;

        const initiallyOpen = button.getAttribute('aria-expanded') === 'true';
        panel.hidden = !initiallyOpen;
        button.textContent = initiallyOpen ? button.dataset.openLabel : button.dataset.closeLabel;

        button.addEventListener('click', () => {
            const isOpen = panel.hidden;
            panel.hidden = !isOpen;
            button.setAttribute('aria-expanded', String(isOpen));
            button.textContent = isOpen ? button.dataset.openLabel : button.dataset.closeLabel;
            if (isOpen) panel.querySelector('input:not([type="hidden"]), select, textarea')?.focus();
        });
    });

    async function loadAdminComplaintAttachments(complaintId) {
        const list = document.getElementById('adminComplaintAttachments');
        list.textContent = 'Loading attachments...';
        try {
            const response = await fetch('../complaint_attachments.php?complaint_id=' + encodeURIComponent(complaintId));
            const data = await response.json();
            if (!response.ok) throw new Error('Unable to load attachments.');
            if (!data.attachments.length) {
                list.textContent = 'No supporting files.';
                return;
            }
            list.innerHTML = data.attachments.map(attachment =>
                '<a href="../complaint_attachments.php?complaint_id=' + encodeURIComponent(complaintId) + '&attachment_id=' + encodeURIComponent(attachment.id) + '" target="_blank">' +
                escapeAdminChat(attachment.original_name) + ' · ' + Math.max(1, Math.round(attachment.file_size / 1024)) + ' KB</a>'
            ).join('');
        } catch (error) {
            list.textContent = error.message;
        }
    }

    if (!logoutModal) return;

    document.querySelectorAll('[data-open-logout]').forEach(button => {
        button.addEventListener('click', () => logoutModal.classList.add('show'));
    });
    document.querySelectorAll('[data-close-logout]').forEach(button => {
        button.addEventListener('click', () => logoutModal.classList.remove('show'));
    });
    logoutModal.addEventListener('click', event => {
        if (event.target === logoutModal) logoutModal.classList.remove('show');
    });
    document.addEventListener('keydown', event => {
        if (event.key !== 'Escape') return;
        if (complaintModal) complaintModal.classList.remove('show');
        if (logoutModal) logoutModal.classList.remove('show');
    });
})();

let adminChatPollId = null;

function startAdminChatPolling(complaintId) {
    stopAdminChatPolling();
    adminChatPollId = setInterval(() => {
        const modal = document.getElementById('complaintDetailModal');
        if (modal && modal.classList.contains('show')) loadAdminComplaintMessages(complaintId);
    }, 3000);
}

function stopAdminChatPolling() {
    if (adminChatPollId) {
        clearInterval(adminChatPollId);
        adminChatPollId = null;
    }
}

async function loadAdminComplaintMessages(complaintId) {
    const list = document.getElementById('complaintMessageList');
    if (!list.innerHTML) list.textContent = 'Loading messages...';
    try {
        const response = await fetch('complaint_messages.php?complaint_id=' + encodeURIComponent(complaintId));
        const data = await response.json();
        if (!response.ok) throw new Error(data.error || 'Unable to load messages.');
        if (!data.messages.length) {
            list.textContent = 'No messages yet.';
            return;
        }

        list.innerHTML = data.messages.map(message => {
            const isAdmin = message.sender_role === 'admin';
            const senderClass = isAdmin ? 'admin' : (message.sender_role === 'department' ? 'department' : 'student');
            const senderName = isAdmin ? 'Admin (You)' : (message.sender_role === 'department' ? 'Department' : 'Student');
            return '<div class="admin-chat-message ' + senderClass + '"><strong>' + escapeAdminChat(senderName) + '</strong><p>' + escapeAdminChat(message.message) + '</p><small>' + escapeAdminChat(message.created_at) + '</small></div>';
        }).join('');
        list.scrollTop = list.scrollHeight;
    } catch (error) {
        list.textContent = error.message;
    }
}

function escapeAdminChat(value) {
    const element = document.createElement('div');
    element.textContent = value;
    return element.innerHTML;
}

const adminComplaintMessageForm = document.getElementById('adminComplaintMessageForm');
if (adminComplaintMessageForm) {
    adminComplaintMessageForm.addEventListener('submit', async function(event) {
        event.preventDefault();
        const formData = new FormData(this);
        const submit = this.querySelector('button[type="submit"]');
        if (submit) submit.disabled = true;
        try {
            const response = await fetch('complaint_messages.php', { method: 'POST', body: formData });
            const data = await response.json();
            if (!response.ok) {
                alert(data.error || 'Unable to send response.');
                return;
            }
            document.getElementById('adminComplaintMessageText').value = '';
            loadAdminComplaintMessages(formData.get('complaint_id'));
        } catch (_) {
            alert('Network error. Please check your connection and try again.');
        } finally {
            if (submit) submit.disabled = false;
        }
    });
}

const managementConfirmationToast = document.getElementById('adminActionConfirmationToast');
if (managementConfirmationToast) {
    let pendingManagementForm = null;
    const confirmationTitle = document.getElementById('adminActionConfirmationTitle');
    const confirmationMessage = document.getElementById('adminActionConfirmationMessage');
    const confirmButton = managementConfirmationToast.querySelector('[data-confirm-submit]');
    const cancelButton = managementConfirmationToast.querySelector('[data-confirm-cancel]');

    const closeManagementConfirmation = () => {
        managementConfirmationToast.hidden = true;
        if (pendingManagementForm) pendingManagementForm.querySelector('[type="submit"]')?.focus();
        pendingManagementForm = null;
    };

    document.querySelectorAll('form[data-confirmation-message]').forEach(form => {
        form.addEventListener('submit', event => {
            if (form.dataset.confirmed === 'true') {
                delete form.dataset.confirmed;
                return;
            }
            event.preventDefault();
            pendingManagementForm = form;
            confirmationTitle.textContent = form.dataset.confirmationTitle || 'Confirm action';
            confirmationMessage.textContent = form.dataset.confirmationMessage;
            const confirmationLabel = form.dataset.confirmationLabel || 'Confirm';
            confirmButton.textContent = confirmationLabel;
            confirmButton.classList.toggle('danger', /delete|deactivate/i.test(confirmationLabel));
            managementConfirmationToast.hidden = false;
            confirmButton.focus();
        });
    });

    cancelButton.addEventListener('click', closeManagementConfirmation);
    confirmButton.addEventListener('click', () => {
        if (!pendingManagementForm) return;
        const form = pendingManagementForm;
        form.dataset.confirmed = 'true';
        form.requestSubmit();
    });
    document.addEventListener('keydown', event => {
        if (event.key === 'Escape' && !managementConfirmationToast.hidden) {
            closeManagementConfirmation();
        }
    });
}

const managementEditToastOrigins = new WeakMap();
const moveManagementEditToastToBody = form => {
    if (!managementEditToastOrigins.has(form)) {
        managementEditToastOrigins.set(form, {
            parent: form.parentNode,
            nextSibling: form.nextSibling
        });
    }
    document.body.appendChild(form);
};
const closeManagementEditToast = form => {
    form.hidden = true;
    const origin = managementEditToastOrigins.get(form);
    if (!origin || !origin.parent) return;
    const nextSibling = origin.nextSibling && origin.nextSibling.parentNode === origin.parent
        ? origin.nextSibling
        : null;
    origin.parent.insertBefore(form, nextSibling);
};

document.querySelectorAll('.management-entity-form:not([hidden])').forEach(form => {
    moveManagementEditToastToBody(form);
    const editButton = document.querySelector('[data-edit-target="' + form.id + '"]');
    if (editButton) editButton.hidden = true;
});

document.querySelectorAll('[data-edit-target]').forEach(button => {
    button.addEventListener('click', () => {
        document.querySelectorAll('.management-entity-form:not([hidden])').forEach(openForm => {
            closeManagementEditToast(openForm);
            const openButton = document.querySelector('[data-edit-target="' + openForm.id + '"]');
            if (openButton) openButton.hidden = false;
        });
        const form = document.getElementById(button.dataset.editTarget);
        if (!form) return;
        moveManagementEditToastToBody(form);
        form.hidden = false;
        button.hidden = true;
        form.querySelector('input:not([type="hidden"]), select')?.focus();
    });
});

document.querySelectorAll('[data-edit-cancel]').forEach(button => {
    button.addEventListener('click', () => {
        const form = button.closest('form');
        if (!form) return;
        closeManagementEditToast(form);
        const editButton = document.querySelector('[data-edit-target="' + form.id + '"]');
        if (editButton) {
            editButton.hidden = false;
            editButton.focus();
        }
    });
});

document.addEventListener('keydown', event => {
    if (event.key !== 'Escape') return;
    const form = document.querySelector('.management-entity-form:not([hidden])');
    if (!form) return;
    closeManagementEditToast(form);
    const editButton = document.querySelector('[data-edit-target="' + form.id + '"]');
    if (editButton) {
        editButton.hidden = false;
        editButton.focus();
    }
});

document.querySelectorAll('.management-result-toast').forEach(toast => {
    window.setTimeout(() => toast.remove(), 4500);
});