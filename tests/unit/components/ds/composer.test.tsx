import { render, screen, waitFor, within } from '@testing-library/react';
import userEvent from '@testing-library/user-event';

import { Composer, type ComposerAccount, type ComposerChannelOptions, type ComposerPayload } from '@/components/ds';

const accounts: ComposerAccount[] = [
  { id: 'x-1', platform: 'x', handle: '@acme', sub: 'Personal', health: 'ok', initials: 'AC' },
  { id: 'li-1', platform: 'li', handle: 'Acme Inc', sub: 'Company page', health: 'ok', initials: 'AI', displayName: 'Acme Inc', organization: true },
  { id: 'tt-1', platform: 'tt', handle: '@acme.tt', sub: 'Creator', health: 'ok', initials: 'AT' },
  { id: 'fb-1', platform: 'fb', handle: 'Acme Cafe', sub: 'Page', health: 'down', initials: 'AF', displayName: 'Acme Cafe' },
  { id: 'fb-2', platform: 'fb', handle: 'Corner Bakery', sub: 'Page', health: 'ok', initials: 'CB', displayName: 'Corner Bakery', avatarUrl: 'https://cdn.test/bakery.jpg' },
  { id: 'pi-1', platform: 'pi', handle: '@acme.pins', sub: 'Profile', health: 'ok', initials: 'AP' },
  { id: 'yt-1', platform: 'yt', handle: '@acmetv', sub: 'Channel', health: 'ok', initials: 'AV' },
  { id: 'ig-1', platform: 'ig', handle: '@acme.ig', sub: 'Business account', health: 'ok', initials: 'AG' },
];

const VIDEO = [{ id: 'm1', url: 'https://cdn.test/a.mp4', video: true }];
const BOARDS: ComposerChannelOptions = { available: true, reason: null, options: [{ value: 'board-1', label: 'Recipes' }, { value: 'board-2', label: 'Kitchen' }] };
const SECTIONS: Record<string, ComposerChannelOptions> = {
  'board-1': { available: true, reason: null, options: [{ value: 'sec-1', label: 'Sourdough' }] },
  'board-2': { available: true, reason: null, options: [{ value: 'sec-2', label: 'Knives' }] },
};
const CREATOR: ComposerChannelOptions = {
  available: true,
  reason: null,
  options: [{ value: 'FOLLOWER_OF_CREATOR', label: 'Followers' }, { value: 'SELF_ONLY', label: 'Only me' }],
  creator: { nickname: 'Acme Studio', username: 'acme.tt', avatar_url: null, max_video_post_duration_sec: 600 },
  interactions: { comment_disabled: true, duet_disabled: false, stitch_disabled: false },
};

/** Lists Pinterest boards and sections and TikTok creator info, the way the options endpoint does. */
function optionsLoader() {
  return jest.fn(async (_accountId: string, name: string, params?: { board_id: string }): Promise<ComposerChannelOptions> =>
    name === 'boards' ? BOARDS : name === 'sections' ? SECTIONS[params!.board_id] : CREATOR
  );
}

function renderComposer(props: Partial<React.ComponentProps<typeof Composer>> = {}) {
  const onPublish = jest.fn<Promise<void>, [ComposerPayload, unknown]>().mockResolvedValue(undefined);
  render(<Composer accounts={accounts} onPublish={onPublish} {...props} />);
  return { onPublish };
}

beforeAll(() => {
  Element.prototype.scrollIntoView = jest.fn();
});

const account = (name: RegExp) => screen.getByRole('checkbox', { name });
const publishButton = () => screen.getByRole('button', { name: /Publish now/ });

it('starts with the first healthy account and lets several accounts be selected', async () => {
  const { onPublish } = renderComposer();

  expect(account(/^@acme on X/)).toHaveAttribute('aria-checked', 'true');
  expect(account(/Acme Inc/)).toHaveAttribute('aria-checked', 'false');
  expect(account(/Acme Cafe/)).toHaveAttribute('aria-disabled', 'true');

  await userEvent.click(account(/Acme Inc/));
  await userEvent.type(screen.getByLabelText('Post content'), 'Hello both');
  await userEvent.click(publishButton());

  const payload = onPublish.mock.calls[0][0];
  expect(payload.targets.map((t) => [t.accountId, t.platform])).toEqual([
    ['x-1', 'x'],
    ['li-1', 'li'],
  ]);
  expect(payload.text).toBe('Hello both');
});

it('counts characters against the strictest selected network', async () => {
  renderComposer();
  await userEvent.click(account(/Acme Inc/));
  await userEvent.type(screen.getByLabelText('Post content'), 'x'.repeat(281));

  expect(screen.getByText('281/280')).toBeVisible();
  expect(screen.getByRole('alert')).toHaveTextContent('1 characters over the X limit');
  expect(publishButton()).toBeDisabled();

  await userEvent.click(account(/^@acme on X/));
  expect(screen.getByText('281/3000')).toBeVisible();
  expect(screen.queryByRole('alert')).not.toBeInTheDocument();
  expect(publishButton()).toBeEnabled();
});

it('requires what every selected network needs and blocks an empty selection', async () => {
  renderComposer({ initial: { text: 'Launch' } });

  await userEvent.click(account(/@acme\.tt/));
  expect(screen.getByText('TikTok needs a video')).toBeVisible();
  expect(publishButton()).toBeDisabled();

  await userEvent.click(account(/@acme\.tt/));
  await userEvent.click(account(/^@acme on X/));
  expect(publishButton()).toBeDisabled();
});

it('cannot save a draft without an account to post to', async () => {
  renderComposer({ initial: { text: 'Launch' }, onSaveDraft: jest.fn() });

  expect(screen.getByRole('button', { name: 'Save draft' })).toBeEnabled();
  await userEvent.click(account(/^@acme on X/));
  expect(screen.getByRole('button', { name: 'Save draft' })).toBeDisabled();
  expect(screen.getByText('Pick at least one account')).toBeVisible();
});

it('keeps platform settings per account and sends them with each target', async () => {
  const { onPublish } = renderComposer({ loadOptions: optionsLoader(), initial: { text: 'Clip', accountIds: ['x-1', 'tt-1'], media: VIDEO } });

  const tiktok = screen.getByRole('group', { name: 'TikTok settings for @acme.tt' });
  await waitFor(() => expect(within(tiktok).getByRole('combobox', { name: 'Who can view' })).toBeEnabled());
  await userEvent.click(within(tiktok).getByRole('combobox', { name: 'Who can view' }));
  await userEvent.click(await screen.findByRole('option', { name: /Only me/ }));
  await userEvent.click(publishButton());

  const [x, tt] = onPublish.mock.calls[0][0].targets;
  expect(x.accountId).toBe('x-1');
  expect(tt).toMatchObject({ accountId: 'tt-1', platform: 'tt', settings: expect.objectContaining({ ttPrivacy: 'SELF_ONLY' }) });
});

it('needs a Pinterest board from the loaded list, loads its sections, and clears the section when the board changes', async () => {
  const loadOptions = optionsLoader();
  const { onPublish } = renderComposer({ loadOptions, initial: { text: 'Pin', accountIds: ['pi-1'], media: [{ id: 'm1', url: 'https://cdn.test/a.jpg' }] } });

  const panel = screen.getByRole('group', { name: 'Pinterest settings for @acme.pins' });
  await waitFor(() => expect(loadOptions).toHaveBeenCalledWith('pi-1', 'boards', undefined));
  expect(publishButton()).toBeDisabled();
  expect(screen.getByText('Choose a board')).toBeVisible();
  expect(within(panel).getByRole('combobox', { name: 'Section' })).toBeDisabled();

  await waitFor(() => expect(within(panel).getByRole('combobox', { name: 'Board' })).toBeEnabled());
  await userEvent.click(within(panel).getByRole('combobox', { name: 'Board' }));
  expect(screen.getAllByRole('option').map((o) => o.textContent)).toEqual(['Recipes', 'Kitchen']);
  await userEvent.click(screen.getByRole('option', { name: 'Recipes' }));
  expect(loadOptions).toHaveBeenCalledWith('pi-1', 'sections', { board_id: 'board-1' });
  await waitFor(() => expect(within(panel).getByRole('combobox', { name: 'Section' })).toBeEnabled());
  await userEvent.click(within(panel).getByRole('combobox', { name: 'Section' }));
  await userEvent.click(screen.getByRole('option', { name: 'Sourdough' }));
  expect(within(panel).getByRole('combobox', { name: 'Section' })).toHaveTextContent('Sourdough');
  expect(publishButton()).toBeEnabled();

  await userEvent.click(within(panel).getByRole('combobox', { name: 'Board' }));
  await userEvent.click(screen.getByRole('option', { name: 'Kitchen' }));
  expect(within(panel).getByRole('combobox', { name: 'Section' })).not.toHaveTextContent('Sourdough');
  expect(loadOptions).toHaveBeenCalledWith('pi-1', 'sections', { board_id: 'board-2' });

  await userEvent.click(publishButton());
  expect(onPublish.mock.calls[0][0].targets[0].settings).toMatchObject({ piBoard: 'board-2', piSection: null });
});

it('offers YouTube privacy as Public, Unlisted or Private, Public by default, with no playlist', async () => {
  const { onPublish } = renderComposer({ initial: { text: 'Video', accountIds: ['yt-1'], media: VIDEO } });

  const panel = screen.getByRole('group', { name: 'YouTube settings for @acmetv' });
  const privacy = within(panel).getByRole('radiogroup', { name: 'Privacy' });
  expect(within(privacy).getAllByRole('radio').map((r) => r.textContent)).toEqual(['Public', 'Unlisted', 'Private']);
  expect(within(privacy).getByRole('radio', { name: 'Public' })).toHaveAttribute('aria-checked', 'true');
  expect(panel).not.toHaveTextContent(/playlist/i);

  await userEvent.click(within(privacy).getByRole('radio', { name: 'Unlisted' }));
  await userEvent.click(publishButton());
  expect(onPublish.mock.calls[0][0].targets[0].settings).toMatchObject({ ytPrivacy: 'unlisted' });
});

it('lists only the TikTok creator\'s privacy levels with none chosen, and keeps what the creator turned off, off', async () => {
  const loadOptions = optionsLoader();
  const { onPublish } = renderComposer({ loadOptions, initial: { text: 'Clip', accountIds: ['tt-1'], media: VIDEO } });

  const panel = screen.getByRole('group', { name: 'TikTok settings for @acme.tt' });
  expect(await within(panel).findByText(/Posting as Acme Studio/)).toBeVisible();
  expect(loadOptions).toHaveBeenCalledWith('tt-1', 'creator_info', undefined);
  expect(within(panel).getByRole('combobox', { name: 'Who can view' })).toHaveTextContent('Choose who can view');
  expect(publishButton()).toBeDisabled();
  expect(screen.getByText('Choose who can view this TikTok video')).toBeVisible();

  const comments = within(panel).getByRole('switch', { name: 'Allow comments' });
  expect(comments).toBeDisabled();
  expect(comments).toHaveAttribute('aria-checked', 'false');
  expect(within(panel).getByRole('switch', { name: 'Allow Duet' })).toBeEnabled();
  expect(within(panel).getByRole('switch', { name: 'Allow Duet' })).toHaveAttribute('aria-checked', 'true');

  await waitFor(() => expect(within(panel).getByRole('combobox', { name: 'Who can view' })).toBeEnabled());
  await userEvent.click(within(panel).getByRole('combobox', { name: 'Who can view' }));
  expect(screen.getAllByRole('option').map((o) => o.textContent)).toEqual(['Followers', 'Only me']);
  await userEvent.click(screen.getByRole('option', { name: 'Followers' }));
  expect(publishButton()).toBeEnabled();

  await userEvent.click(publishButton());
  expect(onPublish.mock.calls[0][0].targets[0].settings).toMatchObject({ ttPrivacy: 'FOLLOWER_OF_CREATOR', ttComments: false, ttDuet: true });
});

it('asks for TikTok creator info again each time the channel is picked', async () => {
  const loadOptions = optionsLoader();
  renderComposer({ loadOptions, initial: { text: 'Clip' } });

  await userEvent.click(account(/@acme\.tt/));
  await userEvent.click(account(/@acme\.tt/));
  await userEvent.click(account(/@acme\.tt/));

  await waitFor(() => expect(loadOptions.mock.calls.filter(([id, name]) => id === 'tt-1' && name === 'creator_info')).toHaveLength(2));
});

it('shows an options error inside that channel\'s settings', async () => {
  const loadOptions = jest.fn().mockRejectedValue(new Error('The channel must be reconnected before publishing.'));
  renderComposer({ loadOptions, initial: { text: 'Pin', accountIds: ['pi-1'] } });

  const panel = screen.getByRole('group', { name: 'Pinterest settings for @acme.pins' });
  expect(await within(panel).findByRole('alert')).toHaveTextContent('The channel must be reconnected before publishing.');
});

it('sends the Instagram post type that was chosen', async () => {
  const { onPublish } = renderComposer({ initial: { text: 'Reel', accountIds: ['ig-1'], media: VIDEO } });

  await userEvent.click(within(screen.getByRole('group', { name: 'Instagram settings for @acme.ig' })).getByRole('radio', { name: 'Reel' }));
  await userEvent.click(publishButton());

  expect(onPublish.mock.calls[0][0].targets[0].settings).toMatchObject({ igType: 'reel' });
});

it('previews each selected account and follows the chosen tab', async () => {
  renderComposer({ initial: { accountIds: ['x-1', 'li-1'] } });

  const tabs = screen.getAllByRole('tab');
  expect(tabs.map((t) => t.getAttribute('title'))).toEqual(['X · @acme', 'LinkedIn · Acme Inc']);
  expect(screen.getByLabelText('Post content')).toHaveAttribute('placeholder', "What's happening on X?");

  await userEvent.click(tabs[1]);
  expect(tabs[1]).toHaveAttribute('aria-selected', 'true');
  expect(screen.getByLabelText('Post content')).toHaveAttribute('placeholder', "What's happening on LinkedIn?");
});

it('flags a disconnected account that is already part of an edited post', async () => {
  const onReconnect = jest.fn();
  renderComposer({ mode: 'edit', initial: { accountIds: ['fb-1'], text: 'Old post' }, onReconnect });

  expect(account(/Acme Cafe/)).toHaveAttribute('aria-checked', 'true');
  await userEvent.click(screen.getByRole('button', { name: 'Reconnect' }));
  expect(onReconnect).toHaveBeenCalledWith('fb-1');
});

it('reports every newly selected account so the caller can load its options', async () => {
  const onAccountChange = jest.fn();
  renderComposer({ onAccountChange });

  expect(onAccountChange).toHaveBeenCalledWith('x-1', 'x');
  await userEvent.click(account(/Acme Inc/));
  expect(onAccountChange).toHaveBeenCalledWith('li-1', 'li');
});

it('tells the AI which networks are selected and the strictest limit', async () => {
  const run = jest.fn().mockResolvedValue([{ title: 'Shorten', text: 'Short.' }]);
  renderComposer({ initial: { accountIds: ['x-1', 'li-1'], text: 'Long text' }, ai: { actions: ['Shorten'], run } });

  await userEvent.click(screen.getByRole('button', { name: /AI/ }));
  await userEvent.click(screen.getByRole('button', { name: 'Shorten' }));

  expect(run).toHaveBeenCalledWith('Shorten', 'Long text', { platforms: ['x', 'li'], limit: 280 });
});

it('says a queued publish is on its way rather than live', async () => {
  const onPublish = jest.fn().mockResolvedValue({ queued: true });
  renderComposer({ initial: { accountIds: ['x-1', 'li-1'], text: 'Ship it' }, onPublish });

  await userEvent.click(publishButton());

  expect(await screen.findByRole('status')).toHaveTextContent('Publishing to X and LinkedIn');
  expect(screen.getByRole('status')).not.toHaveTextContent('Live now');
});

it('treats each Facebook Page and LinkedIn Company page as its own channel, with no Page or organisation picker', async () => {
  const { onPublish } = renderComposer({ initial: { accountIds: ['fb-2', 'li-1'], text: 'Fresh bread' } });

  const page = account(/Corner Bakery on Facebook/);
  expect(page).toHaveTextContent('Page');
  expect(page.querySelector('img')).toHaveAttribute('src', 'https://cdn.test/bakery.jpg');
  expect(account(/Acme Inc on LinkedIn/)).toHaveTextContent('Company page');
  expect(screen.queryByRole('group', { name: /Facebook settings/ })).not.toBeInTheDocument();
  expect(screen.queryByRole('group', { name: /LinkedIn settings/ })).not.toBeInTheDocument();
  expect(screen.queryByText('Publish as Page')).not.toBeInTheDocument();
  expect(screen.queryByText('Post as')).not.toBeInTheDocument();

  await userEvent.click(publishButton());
  expect(onPublish.mock.calls[0][0].targets.map((t) => t.accountId)).toEqual(['li-1', 'fb-2']);
});

it('previews a Facebook Page and a LinkedIn Company page under the channel name', async () => {
  renderComposer({ initial: { accountIds: ['fb-2', 'li-1'], text: 'Fresh bread' } });

  expect(screen.getAllByText('Acme Inc')).toHaveLength(2);
  await userEvent.click(screen.getByRole('tab', { name: /Corner Bakery/ }));
  expect(screen.getAllByText('Corner Bakery')).toHaveLength(2);
});
