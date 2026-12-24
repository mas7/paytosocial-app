import { Metadata } from 'next';

import { LegalDocument } from '@/components/ds';

export const metadata: Metadata = {
  title: 'Terms of Service - PayToSocial FZ-LLC',
  description: 'Terms and conditions for using PayToSocial FZ-LLC.',
};

export default function TermsPage() {
  return (
    <LegalDocument
      reference="LEGAL · TERMS-2026-001"
      title="Terms of Service"
      updated="October 13, 2026"
      lead={
        <>
          {/* DRAFT: subscription terms drafted 2026-10-09, updated 2026-10-13 — review with legal counsel before launch. */}
          <p>
            <strong>
              These Terms of Service (&ldquo;Terms&rdquo;) govern your use of PayToSocial FZ-LLC, a social media
              scheduling platform offered as a monthly subscription.
            </strong>
          </p>
          <p>
            PayToSocial enables you to schedule and publish content to TikTok, Twitter, LinkedIn, Facebook,
            Instagram, YouTube, Pinterest, and Snapchat. By using our service, you agree to these Terms.
          </p>
        </>
      }
      summary={[
        "Be respectful. Don't spam or post illegal content.",
        '$49/month after a 30-day free trial (no card needed). Cancel anytime; fees are non-refundable.',
        'We can suspend or terminate accounts that violate these terms.',
        "We're not responsible for posts failing due to social platform changes.",
        "You own your content. We don't claim any rights to your posts.",
      ]}
      contact={{
        email: 'legal@paytosocial.com',
        team: 'PayToSocial FZ-LLC Legal Team',
        // Free-zone level only: replace with the registered office on the trade licence before launch.
        address: ['Dubai Internet City', 'Dubai, United Arab Emirates'],
        stamp: 'Binding agreement',
      }}
      sections={[
        {
          id: 'acceptance',
          title: 'Acceptance of Terms',
          children: (
            <>
              <p>
                By creating an account and using PayToSocial, you agree to these Terms of Service. If you
                don&apos;t agree, please don&apos;t use the service.
              </p>
              <p>
                These terms create a legal contract between you and PayToSocial FZ-LLC. We may update these terms
                occasionally—if we do, we&apos;ll notify you via email 30 days before changes take effect.
              </p>
              <p>
                <strong>You must be:</strong>
              </p>
              <ul>
                <li>At least 18 years old</li>
                <li>Able to enter into legally binding contracts</li>
                <li>Not prohibited from using the service under applicable law</li>
              </ul>
            </>
          ),
        },
        {
          id: 'account',
          title: 'Account Registration',
          children: (
            <>
              <p>
                <strong>Creating your account:</strong>
              </p>
              <ul>
                <li>You must provide accurate, current information</li>
                <li>You&apos;re responsible for maintaining account security</li>
                <li>Don&apos;t share your password or let others access your account</li>
                <li>Notify us immediately if your account is compromised</li>
              </ul>
              <p>
                <strong>One account per person:</strong>
              </p>
              <ul>
                <li>You may only create one account</li>
                <li>If you need multiple accounts for businesses, contact us</li>
              </ul>
              <p>
                <strong>Account termination:</strong>
              </p>
              <ul>
                <li>
                  You can delete your account anytime (Settings → Your data → Delete account). Workspaces you own are deleted with
                  it; transfer one first to keep it for your team
                </li>
                <li>We can suspend or terminate accounts that violate these terms</li>
                <li>Unpaid balances remain due even after termination</li>
              </ul>
            </>
          ),
        },
        {
          id: 'subscription',
          title: 'Subscription & Pricing',
          children: (
            <>
              <p>
                <strong>One plan:</strong>
              </p>
              <ul>
                <li>PayToSocial is offered as a single subscription plan at $49 USD per month</li>
                <li>
                  The plan includes unlimited workspaces, social accounts, posts, and team members, and all features
                  available in the service
                </li>
                <li>There are no tiers, add-ons, or usage-based charges</li>
              </ul>
              <p>
                <strong>Team members:</strong>
              </p>
              <ul>
                <li>The subscription is held by the workspace owner</li>
                <li>Team members invited to a workspace are covered by the owner&apos;s subscription and are not billed</li>
                <li>
                  If the owner&apos;s subscription ends or is suspended, publishing is paused for every workspace
                  covered by it
                </li>
              </ul>
              <p>
                <strong>Taxes:</strong>
              </p>
              <ul>
                <li>Prices are in US dollars and don&apos;t include sales tax, VAT, or other local taxes</li>
                <li>Taxes may be added where applicable, and you&apos;re responsible for paying them</li>
              </ul>
            </>
          ),
        },
        {
          id: 'trial',
          title: 'Free Trial',
          children: (
            <>
              <ul>
                <li>New accounts get a 30-day free trial with full access to the service</li>
                <li>No credit card or payment method is required to start the trial</li>
                <li>The trial starts when you sign up</li>
                <li>Each account is eligible for one free trial</li>
                <li>
                  The trial ends automatically after 30 days. When it ends, publishing stops until you subscribe
                </li>
                <li>You will not be charged unless you choose to subscribe</li>
              </ul>
            </>
          ),
        },
        {
          id: 'billing',
          title: 'Billing, Cancellation & Refunds',
          children: (
            <>
              <p>
                <strong>Billing:</strong>
              </p>
              <ul>
                <li>The subscription is billed monthly in advance through Stripe</li>
                <li>It renews automatically each month until you cancel</li>
                <li>
                  By subscribing, you authorize us to charge your payment method the monthly fee, plus applicable
                  taxes, at the start of each billing period
                </li>
              </ul>
              <p>
                <strong>Cancellation:</strong>
              </p>
              <ul>
                <li>You can cancel anytime from your billing settings</li>
                <li>Cancellation takes effect at the end of your current billing period</li>
                <li>You keep access to the service until then, and you won&apos;t be charged again</li>
              </ul>
              <p>
                <strong>Refunds:</strong>
              </p>
              <ul>
                <li>Subscription fees are non-refundable</li>
                <li>
                  We don&apos;t provide refunds or credits for partial months or unused time, except where required by
                  applicable law
                </li>
              </ul>
              <p>
                <strong>Failed payments:</strong>
              </p>
              <ul>
                <li>If a payment fails, we may retry the charge and notify you</li>
                <li>Access to publishing may be suspended until payment succeeds</li>
              </ul>
              <p>
                <strong>Price changes:</strong>
              </p>
              <ul>
                <li>
                  We&apos;ll give you at least 30 days&apos; notice before a price change applies to your
                  subscription
                </li>
                <li>A new price takes effect at your next renewal after the notice period</li>
                <li>If you don&apos;t agree with the new price, you may cancel before it applies</li>
              </ul>
            </>
          ),
        },
        {
          id: 'acceptable-use',
          title: 'Acceptable Use',
          children: (
            <>
              <p>
                <strong>You may use PayToSocial to:</strong>
              </p>
              <ul>
                <li>Schedule and publish legitimate social media content</li>
                <li>Manage multiple social accounts you own or have permission to access</li>
                <li>Promote your business, products, or services</li>
                <li>
                  Post content to TikTok and other platforms in compliance with each platform&apos;s terms of
                  service and community guidelines
                </li>
              </ul>
              <p>
                <strong>You may NOT:</strong>
              </p>
              <ul>
                <li>
                  <strong>Spam:</strong> Automate, bulk post, or violate platform policies
                </li>
                <li>
                  <strong>Violate platform terms:</strong> Post content that violates TikTok, Twitter, LinkedIn,
                  Facebook, Instagram, YouTube, Pinterest, or Snapchat terms of service or community guidelines
                </li>
                <li>
                  <strong>Illegal content:</strong> Post anything illegal, fraudulent, or harmful
                </li>
                <li>
                  <strong>Hate speech:</strong> Post racist, sexist, or discriminatory content
                </li>
                <li>
                  <strong>Impersonation:</strong> Pretend to be someone else or misrepresent yourself
                </li>
                <li>
                  <strong>Abuse:</strong> Harass, threaten, or bully others
                </li>
                <li>
                  <strong>Malware:</strong> Distribute viruses, malware, or phishing links
                </li>
                <li>
                  <strong>Unauthorized access:</strong> Hack, scrape, or reverse engineer the service
                </li>
                <li>
                  <strong>Reselling:</strong> Resell or white-label PayToSocial without permission
                </li>
                <li>
                  <strong>TikTok-specific:</strong> Violate TikTok Developer Terms of Service, TikTok Data Sharing
                  Agreement, or misuse TikTok&apos;s Content Posting API
                </li>
              </ul>
              <p>
                <strong>Violation consequences:</strong>
              </p>
              <ul>
                <li>Account suspension or termination</li>
                <li>Loss of scheduled posts</li>
                <li>No refunds of subscription fees</li>
                <li>Legal action if necessary</li>
              </ul>
            </>
          ),
        },
        {
          id: 'ip',
          title: 'Intellectual Property',
          children: (
            <>
              <p>
                <strong>Your content:</strong>
              </p>
              <ul>
                <li>You own all content you create and post</li>
                <li>You grant us a license to store, process, and publish your content</li>
                <li>This license ends when you delete content or your account</li>
                <li>You&apos;re responsible for ensuring you have rights to post content (images, videos, text)</li>
              </ul>
              <p>
                <strong>Our service:</strong>
              </p>
              <ul>
                <li>PayToSocial owns all code, design, branding, and features</li>
                <li>You may not copy, modify, or create derivative works</li>
                <li>You may not use our name or logo without permission</li>
              </ul>
            </>
          ),
        },
        {
          id: 'availability',
          title: 'Service Availability',
          children: (
            <>
              <p>
                <strong>Uptime:</strong>
              </p>
              <ul>
                <li>We aim for 99.9% uptime</li>
                <li>Scheduled maintenance will be announced 48 hours in advance</li>
                <li>We&apos;re not liable for downtime caused by third parties (hosting providers, social platforms)</li>
              </ul>
              <p>
                <strong>Social platform changes:</strong>
              </p>
              <ul>
                <li>
                  <strong>PayToSocial relies on APIs from TikTok</strong> (Content Posting API), Twitter, LinkedIn,
                  Facebook, Instagram, YouTube, Pinterest, and Snapchat
                </li>
                <li>If any platform changes their APIs, policies, or terms of service, features may break temporarily</li>
                <li>
                  We&apos;re not responsible for posts failing due to platform changes, API deprecations, or policy
                  updates
                </li>
                <li>
                  We&apos;ll work to fix issues as soon as possible, but can&apos;t guarantee timelines (platform
                  API changes are beyond our control)
                </li>
                <li>
                  <strong>TikTok-specific:</strong> If TikTok updates their API requirements or disables developer
                  access, posting to TikTok may be temporarily or permanently unavailable
                </li>
              </ul>
              <p>
                <strong>No guarantees:</strong>
              </p>
              <ul>
                <li>We don&apos;t guarantee posts will publish successfully 100% of the time</li>
                <li>We don&apos;t guarantee your social accounts won&apos;t be banned (follow platform rules!)</li>
                <li>We don&apos;t guarantee specific post performance or engagement</li>
              </ul>
            </>
          ),
        },
        {
          id: 'liability',
          title: 'Limitation of Liability',
          children: (
            <>
              <p>
                <strong>To the maximum extent permitted by law:</strong>
              </p>
              <ul>
                <li>PayToSocial FZ-LLC is provided &ldquo;AS IS&rdquo; without warranties of any kind</li>
                <li>We&apos;re not liable for lost profits, data, or business opportunities</li>
                <li>Our total liability is limited to the amount you paid in the past 12 months</li>
                <li>
                  We&apos;re not liable for issues caused by third-party services (hosting providers, Stripe, social
                  platforms)
                </li>
              </ul>
              <p>
                <strong>Indemnification:</strong>
              </p>
              <ul>
                <li>You agree to indemnify PayToSocial FZ-LLC against claims arising from your use of the service</li>
                <li>This includes legal fees if someone sues us because of content you posted</li>
              </ul>
            </>
          ),
        },
        {
          id: 'disputes',
          title: 'Dispute Resolution',
          children: (
            <>
              <p>
                <strong>Governing law:</strong>
              </p>
              <ul>
                <li>These terms are governed by the laws of the United Arab Emirates as applied in the Emirate of Dubai</li>
                <li>The courts of Dubai have exclusive jurisdiction over any dispute arising from these terms or the service</li>
              </ul>
              <p>
                <strong>Before going to court:</strong>
              </p>
              <ul>
                <li>Email legal@paytosocial.com first; we will try to resolve the dispute informally within 30 days</li>
                <li>Nothing in these terms limits rights you have under the consumer protection laws of your country of residence</li>
              </ul>
            </>
          ),
        },
        {
          id: 'changes',
          title: 'Changes to Service',
          children: (
            <>
              <p>We reserve the right to:</p>
              <ul>
                <li>Modify, suspend, or discontinue the service at any time</li>
                <li>Add or remove features</li>
                <li>Change pricing with at least 30 days&apos; notice, as described in Billing, Cancellation &amp; Refunds</li>
                <li>Update these terms with notice</li>
              </ul>
              <p>
                If we make material changes that negatively affect you, you may cancel your subscription before the
                change takes effect. Your access continues until the end of your current billing period.
              </p>
            </>
          ),
        },
      ]}
    />
  );
}
