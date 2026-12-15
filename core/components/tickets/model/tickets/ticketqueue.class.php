<?php

class TicketQueue extends xPDOSimpleObject
{

    /**
     * @param modUser|null $user - preloaded user (cron batch preload, #277)
     * @param modUserProfile|null $profile - preloaded profile matching $user
     * @return bool
     */
    public function Send($user = null, $profile = null)
    {
        /** @var modPHPMailer $mail */
        $mail = $this->xpdo->getService('mail', 'mail.modPHPMailer');
        $mail->setHTML(true);

        $mail->set(modMail::MAIL_SUBJECT, $this->subject);
        $mail->set(modMail::MAIL_BODY, $this->body);
        $mail->set(modMail::MAIL_SENDER,
            $this->xpdo->getOption('tickets.mail_from', null, $this->xpdo->getOption('emailsender'), true)
        );
        $mail->set(modMail::MAIL_FROM,
            $this->xpdo->getOption('tickets.mail_from', null, $this->xpdo->getOption('emailsender'), true)
        );
        $mail->set(modMail::MAIL_FROM_NAME,
            $this->xpdo->getOption('tickets.mail_from_name', null, $this->xpdo->getOption('site_name'), true)
        );

        $email = $this->get('email');
        if (func_num_args() === 0) {
            $user = $this->getOne('User');
            $profile = $user ? $user->getOne('Profile') : null;
        }
        if ($user) {
            if (!$user->get('active') || !$profile || $profile->get('blocked')) {
                $this->xpdo->log(xPDO::LOG_LEVEL_ERROR,
                    '[Tickets] TicketQueue letter #' . $this->get('id') . ' skipped: user is not active.');
                return false;
            }
            if (empty($email)) {
                $email = $profile->get('email');
            }
        }

        if (empty($email)) {
            $this->xpdo->log(xPDO::LOG_LEVEL_ERROR,
                '[Tickets] TicketQueue letter #' . $this->get('id') . ' skipped: no recipient email.');
            return false;
        }

        $mail->address('to', $email);
        if (!$mail->send()) {
            $this->xpdo->log(xPDO::LOG_LEVEL_ERROR,
                'An error occurred while trying to send the email: ' . $mail->mailer->ErrorInfo);

            $mail->reset();

            return false;
        }
        $mail->reset();

        return true;
    }

}