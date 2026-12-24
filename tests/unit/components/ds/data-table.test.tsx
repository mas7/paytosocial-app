import { render, screen } from '@testing-library/react';
import userEvent from '@testing-library/user-event';

import { type Column, DataTable } from '@/components/ds';

interface Row {
  id: string;
  name: string;
}

const rows: Row[] = [
  { id: '1', name: 'Charlie' },
  { id: '2', name: 'Alpha' },
  { id: '3', name: 'Bravo' },
];

const columns: Column<Row>[] = [
  {
    key: 'name',
    label: 'Name',
    sortValue: (row) => row.name,
    render: (row) => row.name,
  },
];

describe('DataTable', () => {
  it('sorts rows by a sortable column', async () => {
    render(<DataTable columns={columns} rows={rows} rowKey={(row) => row.id} pageSize={2} />);

    await userEvent.click(screen.getByRole('button', { name: /^Name/ }));

    expect(
      screen
        .getAllByRole('row')
        .slice(1)
        .map((row) => row.textContent)
    ).toEqual(['Alpha', 'Bravo']);
  });

  it('clears page selection when moving to another page', async () => {
    render(
      <DataTable
        columns={columns}
        rows={rows}
        rowKey={(row) => row.id}
        selectable
        pageSize={2}
        pageSizes={[2]}
      />
    );

    await userEvent.click(screen.getByRole('checkbox', { name: 'Select all on this page' }));
    expect(screen.getByText('2 selected')).toBeVisible();

    await userEvent.click(screen.getByRole('button', { name: 'Next page' }));

    expect(screen.queryByText('2 selected')).not.toBeInTheDocument();
    expect(screen.getByRole('button', { name: 'Page 2' })).toHaveAttribute('aria-current', 'page');
  });
});
