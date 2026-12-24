import { render, screen } from '@testing-library/react';
import userEvent from '@testing-library/user-event';

import { NumberInput, PasswordInput } from '@/components/ds';

describe('design-system form controls', () => {
  it('does not increase a number beyond its maximum', async () => {
    const onChange = jest.fn();
    render(<NumberInput label="Retries" value={5} min={0} max={5} onChange={onChange} />);

    await userEvent.click(screen.getByRole('button', { name: 'Increase Retries' }));

    expect(onChange).not.toHaveBeenCalled();
  });

  it('decreases a number by one', async () => {
    const onChange = jest.fn();
    render(<NumberInput label="Retries" value={3} min={0} max={5} onChange={onChange} />);

    await userEvent.click(screen.getByRole('button', { name: 'Decrease Retries' }));

    expect(onChange).toHaveBeenCalledWith(2);
  });

  it('reveals and hides a password', async () => {
    render(
      <PasswordInput
        id="password"
        label="Password"
        value="secret123"
        onChange={jest.fn()}
        autoComplete="current-password"
      />
    );

    const input = screen.getByLabelText('Password');
    await userEvent.click(screen.getByRole('button', { name: 'Show password' }));
    expect(input).toHaveAttribute('type', 'text');

    await userEvent.click(screen.getByRole('button', { name: 'Hide password' }));
    expect(input).toHaveAttribute('type', 'password');
  });
});
