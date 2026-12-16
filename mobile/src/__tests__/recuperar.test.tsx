import { fireEvent, screen, waitFor } from '@testing-library/react-native';
import { router, useLocalSearchParams } from 'expo-router';

import Login from '@/app/login';
import Recuperar from '@/app/recuperar';
import { ApiError } from '@/lib/api';

import { renderizar, simularApi } from './utils';

jest.mock('@/lib/api', () => require('./utils').mockApi());
jest.mock('@/lib/auth', () => ({ useAuth: () => ({ ingresar: jest.fn() }) }));
jest.mock('expo-router', () => ({
  router: { back: jest.fn(), push: jest.fn(), dismissTo: jest.fn() },
  useLocalSearchParams: jest.fn(() => ({})),
}));

const GENERICA = 'Si los datos corresponden a una cuenta, te mandamos un código por correo o por WhatsApp.';

beforeEach(() => jest.clearAllMocks());

async function pedirCodigo(usuario = ' 30123456 ') {
  await fireEvent.changeText(screen.getByLabelText('DNI, usuario o email'), usuario);
  await fireEvent.press(screen.getByText('Mandarme el código'));
}

it('pide el código, confirma la contraseña nueva y vuelve al login con aviso', async () => {
  const llamadas = simularApi({
    'POST auth/recuperar': { ok: true, mensaje: GENERICA },
    'POST auth/recuperar/confirmar': { ok: true },
  });
  await renderizar(<Recuperar />);

  await pedirCodigo();
  expect(await screen.findByText(GENERICA)).toBeTruthy();
  expect(llamadas[0].body).toEqual({ usuario: '30123456' });

  await fireEvent.changeText(screen.getByLabelText('Código'), '123 456');
  await fireEvent.changeText(screen.getByLabelText('Contraseña nueva'), 'redoblante');
  await fireEvent.changeText(screen.getByLabelText('Repetila'), 'redoblante');
  await fireEvent.press(screen.getByText('Cambiar contraseña'));

  await waitFor(() => expect(router.dismissTo).toHaveBeenCalledWith({ pathname: '/login', params: { aviso: 'clave_recuperada', usuario: '30123456' } }));
  expect(llamadas[1].body).toEqual({ usuario: '30123456', codigo: '123456', password: 'redoblante', password_confirmation: 'redoblante' });
});

it('valida en el teléfono antes de mandar', async () => {
  const llamadas = simularApi({ 'POST auth/recuperar': { ok: true, mensaje: GENERICA } });
  await renderizar(<Recuperar />);
  await fireEvent.press(screen.getByText('Mandarme el código'));
  expect(await screen.findByText('Escribí tu DNI, usuario o email.')).toBeTruthy();
  expect(llamadas).toHaveLength(0);

  await pedirCodigo();
  await screen.findByText(GENERICA);
  await fireEvent.changeText(screen.getByLabelText('Contraseña nueva'), 'corta');
  await fireEvent.changeText(screen.getByLabelText('Repetila'), 'otra');
  await fireEvent.press(screen.getByText('Cambiar contraseña'));
  expect(await screen.findByText('Escribí el código que te mandamos.')).toBeTruthy();
  expect(screen.getByText('Al menos 8 letras o números.')).toBeTruthy();
  expect(screen.getByText('Las dos contraseñas no coinciden.')).toBeTruthy();
  expect(llamadas).toHaveLength(1);
});

it('muestra el código vencido junto al campo y no sale de la pantalla', async () => {
  simularApi({
    'POST auth/recuperar': { ok: true, mensaje: GENERICA },
    'POST auth/recuperar/confirmar': () => {
      throw new ApiError(422, 'El código no es válido o venció. Pedí uno nuevo.', { codigo: ['El código no es válido o venció. Pedí uno nuevo.'] });
    },
  });
  await renderizar(<Recuperar />);
  await pedirCodigo();
  await screen.findByText(GENERICA);
  await fireEvent.changeText(screen.getByLabelText('Código'), '000000');
  await fireEvent.changeText(screen.getByLabelText('Contraseña nueva'), 'redoblante');
  await fireEvent.changeText(screen.getByLabelText('Repetila'), 'redoblante');
  await fireEvent.press(screen.getByText('Cambiar contraseña'));

  expect((await screen.findAllByText('El código no es válido o venció. Pedí uno nuevo.')).length).toBeGreaterThan(0);
  expect(router.dismissTo).not.toHaveBeenCalled();
});

it('con demasiados intentos explica que hay que esperar', async () => {
  simularApi({
    'POST auth/recuperar': () => {
      throw new ApiError(429, 'Demasiados intentos. Esperá un minuto.');
    },
  });
  await renderizar(<Recuperar />);
  await pedirCodigo();
  expect(await screen.findByText('Hiciste muchos intentos seguidos. Esperá unos minutos y probá de nuevo.')).toBeTruthy();
  expect(screen.queryByLabelText('Código')).toBeNull();
});

it('el login muestra el aviso de contraseña cambiada y completa el usuario', async () => {
  (useLocalSearchParams as jest.Mock).mockReturnValue({ aviso: 'clave_recuperada', usuario: '30123456' });
  await renderizar(<Login />);
  expect(screen.getByText('Listo: cambiaste tu contraseña. Entrá con la nueva.')).toBeTruthy();
  await waitFor(() => expect(screen.getByLabelText('Usuario, DNI o email').props.value).toBe('30123456'));
});
