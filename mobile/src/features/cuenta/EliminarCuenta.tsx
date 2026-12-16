import { Linking, ScrollView, View } from 'react-native';

import { confirmar, useToast } from '@/components/feedback';
import { Campo, ErrorFormulario, useFormulario } from '@/components/form';
import { Aviso, Boton, Icon, Subtitulo, Tarjeta, Tenue, Texto } from '@/components/ui';
import { api } from '@/lib/api';
import { useAuth } from '@/lib/auth';
import { API_URL } from '@/lib/config';
import { C, E } from '@/lib/theme';

const SE_BORRA = [
  'Tu usuario, el correo y el teléfono de acceso, y tu contraseña.',
  'Las sesiones abiertas en la app y en la web.',
  'Los celulares que reciben notificaciones y tus avisos.',
  'El vínculo entre la cuenta y tu ficha: nadie puede volver a entrar con ella.',
];

const SE_CONSERVA = [
  'Pagos, cuotas, comprobantes y becas (obligaciones contables).',
  'Tu ficha y el legajo escolar: asistencias y progreso.',
  'La constancia de que eliminaste la cuenta (seguridad).',
];

/** Página pública con el detalle (la misma que figura en la tienda). */
export const URL_ELIMINAR_CUENTA = `${API_URL.replace(/\/api\/v1$/, '')}/eliminar-cuenta`;

function Lista({ items, icono, color }: { items: string[]; icono: 'delete-outline' | 'inventory-2'; color: string }) {
  return (
    <Tarjeta>
      {items.map((t) => (
        <View key={t} style={{ flexDirection: 'row', gap: E.s, alignItems: 'flex-start' }}>
          <Icon name={icono} size={20} color={color} accessibilityElementsHidden importantForAccessibility="no" />
          <Texto style={{ flex: 1 }}>{t}</Texto>
        </View>
      ))}
    </Tarjeta>
  );
}

/**
 * Eliminar la cuenta propia (requisito de Google Play). Pide la contraseña, confirma con un diálogo
 * destructivo, llama a DELETE auth/cuenta y cierra la sesión del celular.
 */
export function EliminarCuenta() {
  const { salir } = useAuth();
  const avisar = useToast();
  const f = useFormulario({ password: '' });

  const eliminar = async () => {
    if (!f.valores.password) {
      f.setErrores({ password: 'Escribí tu contraseña para confirmar.' });
      return;
    }
    const seguro = await confirmar({
      titulo: '¿Eliminar tu cuenta?',
      mensaje: 'No se puede deshacer. Se cierra la sesión en todos tus dispositivos.',
      accion: 'Eliminar',
    });
    if (!seguro) return;
    const ok = await f.enviar((d) => api('auth/cuenta', { method: 'DELETE', body: { password: d.password } }));
    if (ok === undefined) return;
    // El servidor ya revocó el token: salir() limpia la sesión, la caché y la cola offline de este celular.
    await salir();
    avisar('Tu cuenta fue eliminada.');
  };

  return (
    <ScrollView style={{ flex: 1, backgroundColor: C.fondo }} contentContainerStyle={{ padding: E.xl, gap: E.m }} keyboardShouldPersistTaps="handled">
      <Aviso tono="peligro" texto="Eliminar la cuenta es definitivo. Si más adelante querés volver a usar la app, vas a tener que crear una cuenta nueva." />

      <Subtitulo>Qué se elimina</Subtitulo>
      <Lista items={SE_BORRA} icono="delete-outline" color={C.peligro} />

      <Subtitulo>Qué se conserva y por qué</Subtitulo>
      <Tenue>Es una escuela: algunos registros no dependen de tu cuenta y hay que guardarlos por ley.</Tenue>
      <Lista items={SE_CONSERVA} icono="inventory-2" color={C.tenue} />
      <Boton titulo="Ver el detalle completo" icono="open-in-new" variante="secundario" onPress={() => void Linking.openURL(URL_ELIMINAR_CUENTA)} />

      <Subtitulo>Confirmá con tu contraseña</Subtitulo>
      <Campo etiqueta="Tu contraseña" valor={f.valores.password} onChange={(x) => f.set('password', x)} error={f.errores.password} secreto requerido autoCapitalize="none" />
      <ErrorFormulario mensaje={f.errorGeneral} />
      <Boton titulo="Eliminar mi cuenta" icono="person-remove" variante="peligro" grande cargando={f.enviando} onPress={() => void eliminar()} />
    </ScrollView>
  );
}
