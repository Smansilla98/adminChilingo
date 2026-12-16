import { act, screen } from '@testing-library/react-native';
import { useLocalSearchParams } from 'expo-router';

import DetalleAuditoria from '@/app/(app)/auditoria/[id]';

import { renderizar, simularApi } from './utils';

jest.mock('@/lib/api', () => require('./utils').mockApi());

const registro = {
  id: 12, accion: 'updated', accion_nombre: 'Modificó', entidad: 'Pago', entidad_id: 3, fecha: '2026-12-01T10:00:00Z',
  usuario: null, origen: null, ip: null, campos: [], antes: null, despues: null,
};

type Nodo = { props: Record<string, any>; children: (Nodo | string)[] };
function buscar(n: Nodo | string | null | undefined, pred: (n: Nodo) => boolean): Nodo {
  const encontrado = (function rec(x: Nodo | string | null | undefined): Nodo | null {
    if (!x || typeof x === 'string') return null;
    if (pred(x)) return x;
    for (const h of x.children ?? []) {
      const r = rec(h);
      if (r) return r;
    }
    return null;
  })(n);
  if (!encontrado) throw new Error('No se encontró el nodo');
  return encontrado;
}

it('el detalle se refresca tirando hacia abajo y el scroll acomoda el teclado', async () => {
  (useLocalSearchParams as jest.Mock).mockReturnValue({ id: '12' });
  const llamadas = simularApi({ 'GET auditoria/12': { data: registro } });
  await renderizar(<DetalleAuditoria />);
  expect(await screen.findByText('Registro')).toBeTruthy();

  const scroll = buscar(screen.root as unknown as Nodo, (n) => n.props?.refreshControl !== undefined);
  expect(scroll.props.automaticallyAdjustKeyboardInsets).toBe(true);
  expect(scroll.props.keyboardShouldPersistTaps).toBe('handled');

  await act(async () => scroll.props.refreshControl.props.onRefresh());
  expect(llamadas.filter((l) => l.ruta === 'auditoria/12')).toHaveLength(2);
});
