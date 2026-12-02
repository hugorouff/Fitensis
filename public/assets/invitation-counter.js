'use strict';

const invitationMessage = document.getElementById('invitation-message');
const invitationCount = document.getElementById('invitation-count');

if (invitationMessage && invitationCount) {
    const updateInvitationCount = () => {
        invitationCount.textContent = `${invitationMessage.value.length} / 1 500 caractères — un message vide utilise le texte par défaut.`;
    };

    invitationMessage.addEventListener('input', updateInvitationCount);
    updateInvitationCount();
}
