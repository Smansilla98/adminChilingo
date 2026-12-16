import { fireEvent, screen } from '@testing-library/react-native';
import { router } from 'expo-router';

import Gestion from '@/app/(app)/(tabs)/gestion';

import { renderizar, simularApi } from './utils';

jest.mock('@/lib/api', () => require('./utils').mockApi());

const me = (modulos: { clave: string; etiqueta: string; icono: string }[]) => ({
  usuario: { id: 1, username: 'u', email: null, nombre: 'U' },
  funciones: [],
  contextos: [],
  modulos,
  permisos: [],
});

beforeEach(() => jest.clearAllMocks());

it('gestión muestra Difusión en Comunidad y abre su pantalla', async () => {
  simularApi({ 'GET me': me([{ clave: 'difusion', etiqueta: 'Difusión', icono: 'campaign' }]) });
  await renderizar(<Gestion />);
  expect(await screen.findByText('Difusión')).toBeTruthy();
  expect(screen.getByText('Comunidad')).toBeTruthy();
  fireEvent.press(screen.getByLabelText('Difusión'));
  expect(router.push).toHaveBeenCalledWith('/difusion');
});

it('gestión muestra Mis shows en Mi espacio y abre la lista del alumno', async () => {
  simularApi({ 'GET me': me([{ clave: 'mis_shows', etiqueta: 'Mis shows', icono: 'theater_comedy' }]) });
  await renderizar(<Gestion />);
  expect(await screen.findByText('Mis shows')).toBeTruthy();
  expect(screen.getByText('Mi espacio')).toBeTruthy();
  fireEvent.press(screen.getByLabelText('Mis shows'));
  expect(router.push).toHaveBeenCalledWith('/shows/mios');
});
