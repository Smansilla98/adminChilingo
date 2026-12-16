import { router } from 'expo-router';
import { useState } from 'react';
import { KeyboardAvoidingView, Platform, ScrollView, StyleSheet, View } from 'react-native';
import { useSafeAreaInsets } from 'react-native-safe-area-context';

import { Campo, ErrorFormulario, useFormulario } from '@/components/form';
import { Aviso, Boton, Tenue, Titulo } from '@/components/ui';
import { api, ApiError } from '@/lib/api';
import { C, E } from '@/lib/theme';

const CLAVE_MINIMA = 8;

/** El límite es por minuto y por hora para la misma cuenta: el mensaje genérico ("un minuto") se queda corto. */
const MENSAJE_LIMITE = 'Hiciste muchos intentos seguidos. Esperá unos minutos y probá de nuevo.';

async function llamar<T>(ruta: string, body: Record<string, string>): Promise<T> {
  try {
    return await api<T>(ruta, { method: 'POST', body });
  } catch (e) {
    if (e instanceof ApiError && e.status === 429) throw new ApiError(429, MENSAJE_LIMITE);
    throw e;
  }
}

/**
 * «Olvidé mi contraseña»: 1) DNI, usuario o email → el servidor manda un código de 6 números por
 * correo o WhatsApp (responde lo mismo exista o no la cuenta); 2) código + contraseña nueva →
 * vuelve al login con el aviso de que ya puede entrar.
 */
export default function Recuperar() {
  const insets = useSafeAreaInsets();
  const [paso, setPaso] = useState<'pedir' | 'confirmar'>('pedir');
  const [mensaje, setMensaje] = useState<string | null>(null);
  const pedido = useFormulario({ usuario: '' });
  const conf = useFormulario({ codigo: '', password: '', password_confirmation: '' });
  const usuario = pedido.valores.usuario.trim();

  const pedirCodigo = async () => {
    const r = await pedido.enviar(
      (d) => llamar<{ ok: boolean; mensaje?: string }>('auth/recuperar', { usuario: d.usuario.trim() }),
      (d): Record<string, string> => (!d.usuario.trim() ? { usuario: 'Escribí tu DNI, usuario o email.' } : {}),
    );
    if (r) {
      setMensaje(r.mensaje ?? 'Si los datos corresponden a una cuenta, te mandamos un código.');
      setPaso('confirmar');
    }
  };

  const confirmar = async () => {
    const r = await conf.enviar(
      (d) => llamar<{ ok: boolean }>('auth/recuperar/confirmar', { usuario, codigo: d.codigo.replace(/\s+/g, ''), password: d.password, password_confirmation: d.password_confirmation }),
      (d): Record<string, string> => ({
        ...(!d.codigo.trim() ? { codigo: 'Escribí el código que te mandamos.' } : {}),
        ...(!d.password ? { password: 'Elegí una contraseña nueva.' } : {}),
        ...(d.password && d.password.length < CLAVE_MINIMA ? { password: 'Al menos 8 letras o números.' } : {}),
        ...(d.password && d.password !== d.password_confirmation ? { password_confirmation: 'Las dos contraseñas no coinciden.' } : {}),
      }),
    );
    if (r) router.dismissTo({ pathname: '/login', params: { aviso: 'clave_recuperada', usuario } } as never);
  };

  return (
    <View style={{ flex: 1, backgroundColor: C.fondo }}>
      <KeyboardAvoidingView style={{ flex: 1 }} behavior={Platform.OS === 'ios' ? 'padding' : 'height'}>
        <ScrollView
          contentContainerStyle={[s.scroll, { paddingTop: Math.max(insets.top, 24) + 8, paddingBottom: Math.max(insets.bottom, 24) + 24 }]}
          keyboardShouldPersistTaps="handled"
          keyboardDismissMode="on-drag">
          <Titulo>Olvidé mi contraseña</Titulo>

          {paso === 'pedir' ? (
            <>
              <Tenue>Escribí tu DNI, usuario o email. Te mandamos un código por correo o por WhatsApp para elegir una contraseña nueva.</Tenue>
              <Campo
                etiqueta="DNI, usuario o email"
                valor={pedido.valores.usuario}
                onChange={(x) => pedido.set('usuario', x)}
                error={pedido.errores.usuario}
                autoCapitalize="none"
                teclado="email-address"
                requerido
              />
              <ErrorFormulario mensaje={pedido.errorGeneral} />
              <Boton titulo="Mandarme el código" icono="send" grande cargando={pedido.enviando} onPress={() => void pedirCodigo()} />
            </>
          ) : (
            <>
              {mensaje && <Aviso tono="info" texto={mensaje} />}
              <Tenue>Cuenta: {usuario}</Tenue>
              <Campo
                etiqueta="Código"
                valor={conf.valores.codigo}
                onChange={(x) => conf.set('codigo', x)}
                error={conf.errores.codigo}
                teclado="number-pad"
                maxLength={12}
                requerido
                ayuda="Los 6 números que te llegaron."
              />
              <Campo etiqueta="Contraseña nueva" valor={conf.valores.password} onChange={(x) => conf.set('password', x)} error={conf.errores.password} secreto autoCapitalize="none" requerido ayuda="Al menos 8 letras o números. No uses tu DNI." />
              <Campo etiqueta="Repetila" valor={conf.valores.password_confirmation} onChange={(x) => conf.set('password_confirmation', x)} error={conf.errores.password_confirmation} secreto autoCapitalize="none" requerido />
              <ErrorFormulario mensaje={conf.errorGeneral} />
              <Boton titulo="Cambiar contraseña" icono="lock-reset" grande cargando={conf.enviando} onPress={() => void confirmar()} />
              <Boton titulo="Pedir otro código" variante="secundario" cargando={pedido.enviando} onPress={() => void pedirCodigo()} />
              <ErrorFormulario mensaje={pedido.errorGeneral} />
              <Boton titulo="Usar otro DNI o email" variante="secundario" onPress={() => setPaso('pedir')} />
            </>
          )}

          <Boton titulo="Volver a entrar" variante="secundario" onPress={() => router.back()} />
          <Tenue style={{ textAlign: 'center' }}>Administración recibe un aviso con tu pedido. Si no te llega el código, te habilitan con una contraseña provisoria que vas a cambiar al entrar.</Tenue>
        </ScrollView>
      </KeyboardAvoidingView>
    </View>
  );
}

const s = StyleSheet.create({ scroll: { flexGrow: 1, paddingHorizontal: E.xl, gap: E.m } });
