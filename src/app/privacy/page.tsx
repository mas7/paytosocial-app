import { Metadata } from 'next';

import { LegalDocument } from '@/components/ds';

export const metadata: Metadata = {
  title: 'Privacy Policy - PayToSocial FZ-LLC',
  description: 'How PayToSocial FZ-LLC collects, uses, and protects your data.',
};

export default function PrivacyPage() {
  return (
    <LegalDocument
      reference="LEGAL · PRIVACY-2026-001"
      title="Privacy Policy"
      updated="October 13, 2026"
      lead={
        <>
          {/* DRAFT: subscription terms drafted 2026-10-09, updated 2026-10-13 — review with legal counsel before launch. */}
          <p>
            <strong>
              This Privacy Policy describes how PayToSocial FZ-LLC (&ldquo;we,&rdquo; &ldquo;us,&rdquo; or
              &ldquo;our&rdquo;) collects, uses, and shares information when you use our social media scheduling
              application (the &ldquo;Service&rdquo;).
            </strong>
          </p>
          <p>
            PayToSocial FZ-LLC is a subscription-based social media scheduling platform that integrates with TikTok,
            Twitter, LinkedIn, Facebook, Instagram, YouTube, Pinterest, and Snapchat to help you schedule and
            publish content across multiple platforms.
          </p>
        </>
      }
      summary={[
        'We collect only what we need to run the service (email, payment info, social media tokens)',
        'We never sell your data. Ever.',
        'We use Stripe for payments (they handle your card info, not us)',
        'You can delete your account and data anytime',
        "We're GDPR compliant",
      ]}
      contact={{
        email: 'privacy@paytosocial.com',
        team: 'PayToSocial Privacy Team',
        // Free-zone level only: replace with the registered office on the trade licence before launch.
        address: ['Dubai Internet City', 'Dubai, United Arab Emirates'],
        stamp: 'GDPR compliant',
      }}
      sections={[
        {
          id: 'collect',
          title: 'Information We Collect',
          children: (
            <>
              <h4>Account information</h4>
              <p>When you sign up for PayToSocial, we collect:</p>
              <ul>
                <li>Email address (for login and notifications)</li>
                <li>Name (for personalization)</li>
                <li>Password (stored only as a one-way hash; we never see your actual password)</li>
                <li>Account creation date and last login time</li>
              </ul>
              <h4>Social media credentials</h4>
              <p>
                When you connect social accounts to PayToSocial, we collect and store OAuth access tokens to enable
                content publishing:
              </p>
              <ul>
                <li>
                  <strong>TikTok:</strong> Access tokens via TikTok&apos;s Content Posting API, account ID, username
                </li>
                <li>
                  <strong>Other platforms:</strong> OAuth tokens from Twitter, LinkedIn, Facebook, Instagram,
                  YouTube, Pinterest, Snapchat
                </li>
                <li>Profile information (username, profile picture) for display purposes</li>
                <li>
                  <strong>We never store your social media passwords</strong> — all authentication uses secure OAuth
                  protocols
                </li>
              </ul>
              <p>
                <strong>TikTok-specific data:</strong> When you connect TikTok, data shared with TikTok is governed
                by TikTok&apos;s Privacy Policy and Business Products (Data) Terms. We use TikTok&apos;s API solely to
                publish your scheduled content on your behalf.
              </p>
              <h4>Payment information</h4>
              <p>When you subscribe:</p>
              <ul>
                <li>Card information is collected and processed by Stripe (PCI-DSS compliant)</li>
                <li>We do not store full card numbers</li>
                <li>We store only the card brand and last four digits for display</li>
                <li>Billing details you enter at checkout are held by Stripe for tax compliance</li>
              </ul>
              <h4>Usage data</h4>
              <p>We collect:</p>
              <ul>
                <li>Posts scheduled and published</li>
                <li>Login times and IP addresses (for security)</li>
                <li>Device and browser type (for compatibility)</li>
              </ul>
              <h4>Assistant conversations</h4>
              <p>
                When you use the AI assistant, we store the messages you send and its replies until you clear the
                conversation, along with any posts it drafts for you to confirm. Nothing is created or published until
                you confirm it.
              </p>
            </>
          ),
        },
        {
          id: 'use',
          title: 'How We Use Your Information',
          children: (
            <>
              <p>
                <strong>To provide the service:</strong>
              </p>
              <ul>
                <li>Schedule and publish your social media posts</li>
                <li>Bill your monthly subscription through Stripe</li>
                <li>Send email notifications (post confirmations, receipts)</li>
              </ul>
              <p>
                <strong>To improve the product:</strong>
              </p>
              <ul>
                <li>Analyze usage patterns (e.g., &ldquo;most users schedule posts on Mondays&rdquo;)</li>
                <li>Fix bugs and improve performance</li>
                <li>Develop new features based on user behavior</li>
              </ul>
              <p>
                <strong>To communicate with you:</strong>
              </p>
              <ul>
                <li>Send transactional emails (receipts, error notifications)</li>
                <li>Occasional product updates (you can opt out)</li>
                <li>Respond to support requests</li>
              </ul>
              <p>
                <strong>For security:</strong>
              </p>
              <ul>
                <li>Detect and prevent fraud</li>
                <li>Monitor for suspicious activity</li>
                <li>Comply with legal obligations</li>
              </ul>
            </>
          ),
        },
        {
          id: 'share',
          title: 'How We Share Your Information',
          children: (
            <>
              <p>
                <strong>Service providers PayToSocial uses:</strong>
              </p>
              <ul>
                <li>
                  <strong>Stripe:</strong> Payment processing (PCI-DSS compliant)
                </li>
                <li>
                  <strong>Hosting and infrastructure providers:</strong> Run the application, its database and file
                  storage
                </li>
                <li>
                  <strong>An email delivery provider:</strong> Transactional emails (receipts, notifications)
                </li>
                <li>
                  <strong>An AI model provider:</strong> Processes the messages you send the assistant, only to answer
                  them
                </li>
              </ul>
              <p>
                <strong>Social media platforms:</strong>
              </p>
              <ul>
                <li>
                  <strong>PayToSocial integrates with TikTok</strong> using TikTok&apos;s Content Posting API to
                  publish your scheduled content. When you connect your TikTok account, we share your access tokens
                  and post content with TikTok to enable publishing.
                </li>
                <li>
                  We send your posts to other platforms (Twitter, LinkedIn, Facebook, Instagram, YouTube, Pinterest,
                  Snapchat) via their respective APIs
                </li>
                <li>
                  Each platform has its own privacy policy that governs how they handle your data: TikTok Privacy
                  Policy and Business Products (Data) Terms; other platforms, see their respective privacy policies
                </li>
                <li>
                  <strong>Technical data shared:</strong> IP addresses, device information, browser type, and
                  geographic location may be collected and shared with platforms for authentication and content
                  delivery purposes
                </li>
              </ul>
              <p>
                <strong>Legal requirements:</strong>
              </p>
              <ul>
                <li>If required by law (e.g., court order, subpoena)</li>
                <li>To protect our rights or prevent illegal activity</li>
              </ul>
              <p>
                <strong>We NEVER:</strong>
              </p>
              <ul>
                <li>Sell your data to advertisers</li>
                <li>Share your data with third-party marketers</li>
                <li>Use your posts or content for AI training without consent</li>
              </ul>
            </>
          ),
        },
        {
          id: 'rights',
          title: 'Your Rights (GDPR & CCPA)',
          children: (
            <>
              <p>You have the right to:</p>
              <p>
                <strong>Access your data:</strong>
              </p>
              <ul>
                <li>Download a copy of all your data (Settings → Your data → Export my data)</li>
              </ul>
              <p>
                <strong>Correct your data:</strong>
              </p>
              <ul>
                <li>Update your email, name, or settings anytime</li>
              </ul>
              <p>
                <strong>Delete your data:</strong>
              </p>
              <ul>
                <li>
                  Delete your account (Settings → Your data → Delete account). Workspaces you own are deleted with it;
                  transfer one first to keep it for your team
                </li>
                <li>All data is permanently deleted within 30 days</li>
              </ul>
              <p>
                <strong>Opt out of marketing:</strong>
              </p>
              <ul>
                <li>Unsubscribe from promotional emails (link in footer)</li>
                <li>You&apos;ll still receive transactional emails (receipts, confirmations)</li>
              </ul>
              <p>
                <strong>Portability:</strong>
              </p>
              <ul>
                <li>Export your data in JSON format</li>
              </ul>
              <p>
                To exercise these rights, email <a href="mailto:privacy@paytosocial.com">privacy@paytosocial.com</a>
              </p>
            </>
          ),
        },
        {
          id: 'security',
          title: 'Data Security',
          children: (
            <>
              <p>We protect your data with:</p>
              <ul>
                <li>
                  <strong>Encryption:</strong> All traffic is encrypted in transit; social account tokens and webhook
                  signing secrets are encrypted in our database
                </li>
                <li>
                  <strong>Access controls:</strong> Only authorized team members can access data
                </li>
                <li>
                  <strong>Regular audits:</strong> Security reviews every quarter
                </li>
                <li>
                  <strong>Password hashing:</strong> Passwords are stored only as salted one-way hashes (we never see
                  your password)
                </li>
              </ul>
              <p>
                No system is 100% secure, but we take security seriously. If there&apos;s ever a breach, we&apos;ll
                notify you within 72 hours.
              </p>
            </>
          ),
        },
        {
          id: 'cookies',
          title: 'Cookies & Tracking',
          children: (
            <>
              <p>We use minimal cookies:</p>
              <p>
                <strong>Essential cookies:</strong>
              </p>
              <ul>
                <li>Session cookie (keeps you logged in)</li>
                <li>CSRF token (security)</li>
              </ul>
              <p>
                <strong>Analytics cookies:</strong>
              </p>
              <ul>
                <li>Anonymous usage analytics (can be disabled in settings)</li>
                <li>No third-party advertising cookies</li>
              </ul>
              <p>You can block cookies in your browser, but some features may not work.</p>
            </>
          ),
        },
        {
          id: 'changes',
          title: 'Changes to This Policy',
          children: (
            <>
              <p>We may update this policy occasionally. If there are material changes, we&apos;ll:</p>
              <ul>
                <li>Email you 30 days before changes take effect</li>
                <li>Post a notice on the website</li>
                <li>Update the &ldquo;Last Updated&rdquo; date at the top</li>
              </ul>
              <p>Continued use after changes = acceptance of new terms.</p>
            </>
          ),
        },
      ]}
    />
  );
}
