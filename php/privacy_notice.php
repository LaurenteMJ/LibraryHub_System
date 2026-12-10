<?php

require_once __DIR__ . '/bootstrap.php';
require_once __DIR__ . '/layout.php';

page_start('Privacy Notice');
?>
<article class="card">
    <p class="eyebrow">PRIVACY &amp; DATA</p>
    <h1>LibraryHub Privacy Notice</h1>
    <div class="prose">
        <p>LibraryHub collects the ID Number, name, birthdate, address, email, username, course/program, preferred library branch, mobile number, authentication answers, and borrowing activity that are needed to verify membership, protect accounts, contact members, and manage library resources.</p>
        <p>Passwords, one-time codes, and authentication answers are stored as one-way hashes. The mobile number is encrypted with AES-256 before storage. Other account data is restricted to authorized library administrators and is not shown to other members.</p>
        <p>Account, borrowing, and security records are retained only as long as needed for library operations and applicable university requirements. Exact retention periods are subject to the university's approved retention schedule; LibraryHub does not currently automatically purge records.</p>
        <p>You may request access, correction, or assistance concerning your information by contacting the LibraryHub administrator through the university library office.</p>
        <p>By registering, you acknowledge this notice and consent to the collection and processing described above in accordance with the Data Privacy Act of 2012 (RA 10173).</p>
    </div>
    <p class="mt-lg"><a class="button button-secondary" href="register.php"><?= lh_icon('arrow-right') ?>Back to registration</a></p>
</article>
<?php page_end(); ?>
