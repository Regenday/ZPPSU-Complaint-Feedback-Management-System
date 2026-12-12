(() => {
    let sidebar = document.getElementById('deptSidebar') || document.querySelector('.dept-sidebar');
    let overlay = document.getElementById('sidebarOverlay');
    if (!overlay && sidebar) {
        overlay = document.createElement('div');
        overlay.id = 'sidebarOverlay';
        overlay.className = 'sidebar-overlay';
        sidebar.parentNode.insertBefore(overlay, sidebar);
    }
    let menuButton = document.getElementById('mobileMenu');
    if (!menuButton && sidebar) {
        menuButton = sidebar.parentNode.querySelector('.mobile-menu');
        if (!menuButton) {
            menuButton = document.createElement('button');
            menuButton.id = 'mobileMenu';
            menuButton.className = 'mobile-menu';
            menuButton.type = 'button';
            menuButton.setAttribute('aria-label', 'Open navigation');
            menuButton.setAttribute('aria-expanded', 'false');
            menuButton.textContent = '☰';
            const topbarLeft = sidebar.parentNode.querySelector('.topbar-left');
            if (topbarLeft) topbarLeft.prepend(menuButton);
        }
    }
    const modal = document.getElementById('updateModal');
    const closeButton = document.getElementById('closeModal');
    const cancelButton = document.getElementById('cancelModal');
    const form = document.getElementById('updateForm');
    let lastFocused = null;

    const closeSidebar = () => {
        sidebar?.classList.remove('open');
        overlay?.classList.remove('show');
        menuButton?.setAttribute('aria-expanded', 'false');
    };
    menuButton?.addEventListener('click', () => {
        const isOpen = sidebar.classList.toggle('open');
        overlay?.classList.toggle('show', isOpen);
        menuButton.setAttribute('aria-expanded', String(isOpen));
    });
    overlay?.addEventListener('click', closeSidebar);
    sidebar?.querySelectorAll('a').forEach(link => link.addEventListener('click', closeSidebar));

    const openModal = button => {
        if (!modal) return;
        lastFocused = button;
        document.getElementById('modalComplaintId').value = button.dataset.id || '';
        document.getElementById('modalTitle').textContent = button.dataset.subject || 'Review complaint';
        document.getElementById('modalReference').textContent = button.dataset.reference || '';
        document.getElementById('modalStudent').textContent = button.dataset.anonymous === '1' ? 'Anonymous' : (button.dataset.student || 'Student');
        document.getElementById('modalCurrentStatus').textContent = button.dataset.status || 'Pending';
        document.getElementById('modalDescription').textContent = button.dataset.description || 'No description provided.';
        document.getElementById('newStatus').value = button.dataset.status === 'Under Review' || button.dataset.status === 'In Progress' || button.dataset.status === 'Resolved' ? button.dataset.status : 'Under Review';
        document.getElementById('remarks').value = '';
        modal.classList.add('open');
        modal.setAttribute('aria-hidden', 'false');
        document.body.style.overflow = 'hidden';
        document.getElementById('newStatus').focus();
    };
    const closeModal = () => {
        modal?.classList.remove('open');
        modal?.setAttribute('aria-hidden', 'true');
        document.body.style.overflow = '';
        lastFocused?.focus();
    };

    document.querySelectorAll('[data-open-update]').forEach(button => button.addEventListener('click', () => openModal(button)));
    closeButton?.addEventListener('click', closeModal);
    cancelButton?.addEventListener('click', closeModal);
    modal?.addEventListener('click', event => { if (event.target === modal) closeModal(); });
    document.addEventListener('keydown', event => { if (event.key === 'Escape' && modal?.classList.contains('open')) closeModal(); });

    form?.addEventListener('submit', event => {
        const remarks = document.getElementById('remarks').value.trim();
        if (!remarks) {
            event.preventDefault();
            document.getElementById('remarks').focus();
            return;
        }
        const submit = form.querySelector('button[type="submit"]');
        if (submit) {
            submit.disabled = true;
            submit.textContent = 'Saving...';
        }
    });

    document.querySelector('.flash-close')?.addEventListener('click', event => event.currentTarget.parentElement.remove());

    const chatModal = document.getElementById('departmentChatModal');
    const chatClose = document.getElementById('departmentChatClose');
    const chatForm = document.getElementById('departmentChatForm');

    const closeChat = () => {
        chatModal?.classList.remove('open');
        chatModal?.setAttribute('aria-hidden', 'true');
        document.body.style.overflow = '';
        stopDepartmentChatPolling();
    };

    const openChat = row => {
        if (!chatModal) return;
        document.getElementById('departmentChatComplaintId').value = row.dataset.id || '';
        document.getElementById('departmentChatTitle').textContent = row.dataset.subject || 'Complaint';
        document.getElementById('departmentChatReference').textContent = 'Reference: ' + (row.dataset.reference || '');
        document.getElementById('departmentChatStudent').textContent = row.dataset.student || 'Student';
        document.getElementById('departmentChatCategory').textContent = row.dataset.category || '';
        document.getElementById('departmentChatDate').textContent = row.dataset.date || '';
        document.getElementById('departmentChatStatus').textContent = row.dataset.status || '';
        document.getElementById('departmentStatusComplaintId').value = row.dataset.id || '';
        document.getElementById('departmentNewStatus').value = ['Under Review', 'In Progress', 'Resolved', 'Rejected'].includes(row.dataset.status)
            ? row.dataset.status
            : 'Under Review';
        document.querySelector('.department-status-form [name="remarks"]').value = '';
        document.getElementById('departmentChatDescription').textContent = row.dataset.description || 'No description provided.';
        document.getElementById('departmentChatText').value = '';
        document.getElementById('departmentChatStatusMessage').textContent = '';
        chatModal.classList.add('open');
        chatModal.setAttribute('aria-hidden', 'false');
        document.body.style.overflow = 'hidden';
        loadDepartmentMessages(row.dataset.id);
        startDepartmentChatPolling(row.dataset.id);
        loadDepartmentAttachments(row.dataset.id);
    };

    document.querySelectorAll('.department-complaint-row').forEach(row => {
        row.addEventListener('click', () => openChat(row));
        row.addEventListener('keydown', event => {
            if (event.target !== row) return;
            if (event.key === 'Enter' || event.key === ' ') {
                event.preventDefault();
                openChat(row);
            }
        });
    });

    chatClose?.addEventListener('click', closeChat);
    chatModal?.addEventListener('click', event => { if (event.target === chatModal) closeChat(); });
    document.addEventListener('keydown', event => { if (event.key === 'Escape' && chatModal?.classList.contains('open')) closeChat(); });

    chatForm?.addEventListener('submit', async event => {
        event.preventDefault();
        const submit = document.getElementById('departmentChatSubmit');
        const status = document.getElementById('departmentChatStatusMessage');
        submit.disabled = true;
        submit.textContent = 'Sending...';
        status.textContent = '';
        try {
            const response = await fetch('complaint_messages.php', { method: 'POST', body: new FormData(chatForm) });
            const data = await response.json();
            if (!response.ok) {
                status.textContent = data.error || 'Unable to send response.';
            } else {
                document.getElementById('departmentChatText').value = '';
                status.textContent = 'Response sent.';
                await loadDepartmentMessages(document.getElementById('departmentChatComplaintId').value);
            }
        } catch (_) {
            status.textContent = 'Network error. Please check your connection and try again.';
        } finally {
            submit.disabled = false;
            submit.textContent = 'Send response';
        }
    });
})();

let departmentChatPollId = null;

function startDepartmentChatPolling(complaintId) {
    stopDepartmentChatPolling();
    departmentChatPollId = setInterval(() => {
        const modal = document.getElementById('departmentChatModal');
        if (modal && modal.classList.contains('open')) loadDepartmentMessages(complaintId);
    }, 3000);
}

function stopDepartmentChatPolling() {
    if (departmentChatPollId) {
        clearInterval(departmentChatPollId);
        departmentChatPollId = null;
    }
}

async function loadDepartmentMessages(complaintId) {
    const list = document.getElementById('departmentChatMessages');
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
            const sender = message.sender_role === 'department' ? 'Department' : (message.sender_role === 'admin' ? 'Admin' : 'Student');
            return '<div class="department-chat-message ' + escapeDepartmentChat(message.sender_role) + '"><strong>' + escapeDepartmentChat(sender) + '</strong><p>' + escapeDepartmentChat(message.message) + '</p><small>' + escapeDepartmentChat(message.created_at) + '</small></div>';
        }).join('');
        list.scrollTop = list.scrollHeight;
    } catch (error) {
        list.textContent = error.message;
    }
}

async function loadDepartmentAttachments(complaintId) {
    const list = document.getElementById('departmentChatAttachments');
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
            escapeDepartmentChat(attachment.original_name) + ' · ' + Math.max(1, Math.round(attachment.file_size / 1024)) + ' KB</a>'
        ).join('');
    } catch (error) {
        list.textContent = error.message || 'Unable to load attachments.';
    }
}

function escapeDepartmentChat(value) {
    const element = document.createElement('div');
    element.textContent = value;
    return element.innerHTML;
}
