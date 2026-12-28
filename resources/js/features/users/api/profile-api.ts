import ProfileController from '@/actions/App/Features/Users/Controllers/ProfileController';
import { edit as editAppearance } from '@/routes/appearance';
import { edit as editProfile } from '@/routes/profile';
import { send as sendVerificationEmail } from '@/routes/verification';

export const userProfileApi = {
    profileSettings: editProfile,
    appearanceSettings: editAppearance,
    updateProfileForm: ProfileController.update.form,
    deleteAccountForm: ProfileController.destroy.form,
    resendVerificationEmail: sendVerificationEmail,
} as const;
