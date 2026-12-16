import { fireEvent, screen, waitFor } from '@testing-library/react-native';
import { Alert } from 'react-native';

import { EliminarCuenta } from '@/features/cuenta/EliminarCuenta';
import { ApiError } from '@/lib/api';

import { renderizar, simularApi } from './utils';

jest.mock('@/lib/api', () => require('./utils').mockApi());
const mockSalir = jest.fn(async () => undefined);
jest.mock('@/lib/auth', () => ({ useAuth: () => ({ salir: mockSalir }) }));
jest.mock('expo-router', () => ({ router: { back: jest.fn(), push: jest.fn() } }));

/** Simula que la persona toca el botón destructivo del diálogo (o cancela). */
function responderDialogo(aceptar: boolean) {
  return jest.spyOn(Alert, 'alert').mockImplementation((_t, _m, botones) => botones?.[aceptar ? 1 : 0]?.onPress?.());
}

beforeEach(() => jest.clearAllMocks());

it('explica qué se borra y qué se conserva', async () => {
  await renderizar(<EliminarCuenta />);
  expect(screen.getByText('Qué se elimina')).toBeTruthy();
  expect(screen.getByText('Qué se conserva y por qué')).toBeTruthy();
  expect(screen.getByText(/Pagos, cuotas, comprobantes/)).toBeTruthy();
});

it('pide la contraseña antes de preguntar', async () => {
  const dialogo = responderDialogo(true);
  const llamadas = simularApi({});
  await renderizar(<EliminarCuenta />);
  await fireEvent.press(screen.getByText('Eliminar mi cuenta'));
  expect(await screen.findByText('Escribí tu contraseña para confirmar.')).toBeTruthy();
  expect(dialogo).not.toHaveBeenCalled();
  expect(llamadas).toHaveLength(0);
});

it('con la confirmación elimina la cuenta y cierra la sesión', async () => {
  const dialogo = responderDialogo(true);
  const llamadas = simularApi({ 'DELETE auth/cuenta': { ok: true } });
  await renderizar(<EliminarCuenta />);
  await fireEvent.changeText(screen.getByLabelText('Tu contraseña'), 'mi-clave-1');
  await fireEvent.press(screen.getByText('Eliminar mi cuenta'));

  await waitFor(() => expect(mockSalir).toHaveBeenCalled());
  expect(dialogo.mock.calls[0][0]).toBe('¿Eliminar tu cuenta?');
  expect(dialogo.mock.calls[0][2]?.[1]?.style).toBe('destructive');
  expect(llamadas[0]).toMatchObject({ metodo: 'DELETE', ruta: 'auth/cuenta', body: { password: 'mi-clave-1' } });
});

it('si cancela no llama al servidor', async () => {
  responderDialogo(false);
  const llamadas = simularApi({ 'DELETE auth/cuenta': { ok: true } });
  await renderizar(<EliminarCuenta />);
  await fireEvent.changeText(screen.getByLabelText('Tu contraseña'), 'mi-clave-1');
  await fireEvent.press(screen.getByText('Eliminar mi cuenta'));
  await waitFor(() => expect(Alert.alert).toHaveBeenCalled());
  expect(llamadas).toHaveLength(0);
  expect(mockSalir).not.toHaveBeenCalled();
});

it('con la contraseña incorrecta muestra el error y no sale', async () => {
  responderDialogo(true);
  simularApi({
    'DELETE auth/cuenta': () => {
      throw new ApiError(422, 'La contraseña no es correcta.', { password: ['La contraseña no es correcta.'] });
    },
  });
  await renderizar(<EliminarCuenta />);
  await fireEvent.changeText(screen.getByLabelText('Tu contraseña'), 'otra');
  await fireEvent.press(screen.getByText('Eliminar mi cuenta'));

  expect((await screen.findAllByText('La contraseña no es correcta.')).length).toBeGreaterThan(0);
  expect(mockSalir).not.toHaveBeenCalled();
});
