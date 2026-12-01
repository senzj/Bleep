/**
 * Login page interactions: the password visibility toggle. "Remember me" is a
 * single checkbox that also carries the policy consent, and the server records
 * any missing consent timestamps when it is left checked.
 */
document.addEventListener('DOMContentLoaded', () => {
    const passwordInput = document.getElementById('login_password');
    const togglePassword = document.getElementById('toggle_login_password');

    if (togglePassword && passwordInput) {
        togglePassword.addEventListener('click', () => {
            const type = passwordInput.type === 'password' ? 'text' : 'password';
            passwordInput.type = type;

            const eyeIcon = document.getElementById('login_eye_icon');
            const eyeOffIcon = document.getElementById('login_eye_off_icon');

            if (type === 'text') {
                eyeIcon?.classList.add('hidden');
                eyeOffIcon?.classList.remove('hidden');
            } else {
                eyeIcon?.classList.remove('hidden');
                eyeOffIcon?.classList.add('hidden');
            }
        });
    }

    // "Remember me" is a single checkbox on this form; it also carries the
    // policy consent, so the server records missing timestamps when it is on.
});
