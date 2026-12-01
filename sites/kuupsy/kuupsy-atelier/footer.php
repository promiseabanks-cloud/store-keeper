</main><!-- #primary -->

<!-- House Signature Editorial Footer -->
<footer class="site-footer">
    <div class="container-editorial">
        <div class="footer-top">
            <div class="footer-brand">
                <img src="<?php echo esc_url(get_template_directory_uri() . '/assets/images/Kuupsy-logo-white.png'); ?>" alt="<?php bloginfo('name'); ?>" style="height:32px;">
                <p>Fashion is not about becoming someone else. It is about finding more ways to express who you are. Modern luxury rooted in African creative heritage.</p>
            </div>

            <div class="footer-col">
                <h4>Divisions</h4>
                <ul>
                    <li><a href="<?php echo esc_url(kp_main_url('/ready-to-wear/')); ?>">Ready-to-Wear</a></li>
                    <li><a href="<?php echo esc_url(kp_main_url('/bespoke/')); ?>">Bespoke Creations</a></li>
                    <li><a href="<?php echo esc_url(kp_main_url('/bridal/')); ?>">Haute Bridal & Traditional</a></li>
                    <li><a href="<?php echo esc_url(kp_main_url('/previous-works/')); ?>">Previous Works</a></li>
                </ul>
            </div>

            <div class="footer-col">
                <h4>Atelier</h4>
                <ul>
                    <li><a href="#" onclick="KuupsyConcierge.openDrawer(); return false;">AI Fashion Concierge</a></li>
                    <li><a href="#" onclick="KuupsyConcierge.startMeasurementGuide(); return false;">Measurement Assistant</a></li>
                    <li><a href="#" data-booking-trigger data-division="Bespoke">Book Atelier Fitting</a></li>
                    <li><a href="#" data-booking-trigger data-division="Bridal">Bridal Consultation</a></li>
                </ul>
            </div>

            <div class="footer-col">
                <h4>Letters for the Woman Becoming</h4>
                <p style="font-size:0.85rem;color:rgba(247,245,240,0.6);margin-bottom:1rem;">A thoughtful note from Kuupsy featuring style inspiration, new collections, and brand stories.</p>
                <form class="newsletter-form" onsubmit="event.preventDefault(); alert('Thank you for joining the Kuupsy list.');">
                    <input type="email" class="newsletter-input" placeholder="Your email address" required>
                    <button type="submit" class="newsletter-btn">Join</button>
                </form>
            </div>
        </div>

        <nav class="footer-utility" aria-label="Utility Navigation" style="display:flex;flex-wrap:wrap;gap:1.25rem;padding:1.25rem 0;margin-top:1rem;border-top:1px solid rgba(247,245,240,0.12);font-size:0.78rem;text-transform:uppercase;letter-spacing:0.08em;">
            <a href="<?php echo esc_url(kp_main_url('/our-story/')); ?>">Our Story</a>
            <a href="<?php echo esc_url(kp_main_url('/fashion-training/')); ?>">Fashion Training</a>
            <a href="<?php echo esc_url(kp_main_url('/size-guide/')); ?>">Size Guide</a>
            <a href="<?php echo esc_url(kp_main_url('/shipping-returns/')); ?>">Shipping &amp; Returns</a>
            <a href="<?php echo esc_url(kp_main_url('/journal/')); ?>">Journal</a>
            <a href="<?php echo esc_url(kp_main_url('/contact/')); ?>">Contact</a>
        </nav>
        <div class="footer-bottom">
            <div>&copy; <?php echo date('Y'); ?> Kuupsy Fashion House. All Rights Reserved.</div>
            <div class="footer-credit">Designed &amp; developed by <a href="https://bankssolution.ng" target="_blank" rel="noopener">Banks Solution</a></div>
        </div>
    </div>
</footer>

<!-- Floating AI Fashion Concierge Launcher -->
<?php if (!function_exists('kp_is_shop') || !kp_is_shop()) : ?>
<button type="button" class="ai-concierge-floating-launcher" aria-label="<?php esc_attr_e('Open AI Fashion Concierge', 'kuupsy-atelier'); ?>">
    <span class="launcher-icon-wrap">
        <span class="launcher-sparkle" aria-hidden="true">&#10022;</span>
        <span class="launcher-badge-pulse"></span>
    </span>
    <span class="launcher-label">Fashion Concierge</span>
</button>
<?php endif; ?>

<!-- Glassmorphic AI Concierge Drawer Backdrop -->
<div class="ai-drawer-backdrop"></div>

<!-- Glassmorphic AI Concierge Drawer -->
<aside class="ai-concierge-drawer" aria-labelledby="ai-drawer-title">
    <div class="ai-drawer-header">
        <div class="ai-drawer-title-group">
            <h3 id="ai-drawer-title">Atelier AI Concierge</h3>
            <p>Personal Stylist & Fit Assistant</p>
        </div>
        <button type="button" class="btn-drawer-close" aria-label="<?php esc_attr_e('Close Concierge Drawer', 'kuupsy-atelier'); ?>">&times;</button>
    </div>

    <!-- Quick Mode Switcher -->
    <div class="ai-mode-tabs">
        <button type="button" class="mode-tab-btn is-active" data-mode="stylist">Stylist</button>
        <button type="button" class="mode-tab-btn" data-mode="measurements">Measurements Guide</button>
        <button type="button" class="mode-tab-btn" data-mode="occasion">Occasion Finder</button>
    </div>

    <!-- Live Conversation Stream -->
    <div class="ai-chat-messages">
        <div class="ai-message ai-role-assistant">
            <div class="message-avatar">K</div>
            <div class="message-bubble">
                Welcome to the Kuupsy Atelier. I am your personal creative stylist. Ask me for recommendations for an upcoming occasion, explore our Ready-to-Wear, Bespoke, and Bridal collections, or let me guide you through recording your body measurements.
            </div>
        </div>
    </div>

    <!-- Input Form -->
    <div class="ai-drawer-input-area">
        <form class="ai-input-form">
            <input type="text" class="ai-input-field" placeholder="Ask for styles (e.g. 'Birthday gala next weekend')..." autocomplete="off">
            <button type="submit" class="btn-ai-send" aria-label="<?php esc_attr_e('Send Message', 'kuupsy-atelier'); ?>">&#10148;</button>
        </form>
    </div>
</aside>

<?php wp_footer(); ?>
</body>
</html>
