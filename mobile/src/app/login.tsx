import { Image } from 'expo-image';
import { router, useLocalSearchParams } from 'expo-router';
import { useRef, useState } from 'react';
import { KeyboardAvoidingView, Platform, Pressable, ScrollView, StyleSheet, Text, TextInput, View } from 'react-native';
import { useSafeAreaInsets } from 'react-native-safe-area-context';

import { Aviso, Boton, Icon, Tenue } from '@/components/ui';
import { useAuth } from '@/lib/auth';
import { VARIANTE } from '@/lib/config';
import { C, E, TOQUE } from '@/lib/theme';

export default function Login() {
  const { ingresar } = useAuth();
  const insets = useSafeAreaInsets();
  const scrollRef = useRef<ScrollView>(null);
  const claveRef = useRef<TextInput>(null);
  const [usuario, setUsuario] = useState('');
  const [clave, setClave] = useState('');
  const [verClave, setVerClave] = useState(false);
  const [error, setError] = useState<string | null>(null);
  const [enviando, setEnviando] = useState(false);
  // Al volver de «Olvidé mi contraseña» con la clave ya cambiada.
  const params = useLocalSearchParams<{ aviso?: string; usuario?: string }>();
  const claveRecuperada = params.aviso === 'clave_recuperada';
  const [usuarioTraido, setUsuarioTraido] = useState<string | undefined>(undefined);
  if (claveRecuperada && params.usuario && params.usuario !== usuarioTraido) {
    setUsuarioTraido(params.usuario);
    setUsuario(params.usuario);
  }

  const enviar = async () => {
    if (!usuario || !clave) {
      setError('Completá usuario y contraseña.');
      return;
    }
    setEnviando(true);
    setError(null);
    try {
      await ingresar(usuario, clave);
    } catch (e) {
      setError(e instanceof Error ? e.message : 'No se pudo ingresar.');
    } finally {
      setEnviando(false);
    }
  };

  const mostrarClave = () => {
    setTimeout(() => scrollRef.current?.scrollToEnd({ animated: true }), 80);
  };

  return (
    <View style={s.pantalla}>
      <KeyboardAvoidingView style={s.flex} behavior={Platform.OS === 'ios' ? 'padding' : 'height'} keyboardVerticalOffset={Platform.OS === 'ios' ? 8 : 0}>
        <ScrollView
          ref={scrollRef}
          contentContainerStyle={[s.scroll, { paddingTop: Math.max(insets.top, 24) + 12, paddingBottom: Math.max(insets.bottom, 24) + 28 }]}
          keyboardShouldPersistTaps="handled"
          keyboardDismissMode="on-drag"
          showsVerticalScrollIndicator={false}
          bounces>
          <Image source={require('@/assets/images/icon.png')} style={s.logo} contentFit="contain" accessibilityLabel="La Chilinga" />
          <Tenue style={s.centroTexto}>Ingresá con tu usuario del sistema</Tenue>

          <View style={s.form}>
            {claveRecuperada && !error && <Aviso tono="exito" texto="Listo: cambiaste tu contraseña. Entrá con la nueva." />}
            <TextInput
              style={s.input}
              placeholder="Usuario, DNI o email"
              placeholderTextColor={C.tenue}
              autoCapitalize="none"
              autoCorrect={false}
              autoComplete="username"
              textContentType="username"
              value={usuario}
              onChangeText={setUsuario}
              returnKeyType="next"
              blurOnSubmit={false}
              onSubmitEditing={() => claveRef.current?.focus()}
              accessibilityLabel="Usuario, DNI o email"
            />
            <View style={s.claveFila}>
              <TextInput
                ref={claveRef}
                style={[s.input, s.claveInput]}
                placeholder="Contraseña"
                placeholderTextColor={C.tenue}
                secureTextEntry={!verClave}
                autoCapitalize="none"
                autoCorrect={false}
                autoComplete="password"
                textContentType="password"
                value={clave}
                onChangeText={setClave}
                returnKeyType="go"
                onFocus={mostrarClave}
                onSubmitEditing={() => void enviar()}
                accessibilityLabel="Contraseña"
              />
              <Pressable
                onPress={() => setVerClave((v) => !v)}
                style={s.ojo}
                accessibilityRole="button"
                accessibilityLabel={verClave ? 'Ocultar contraseña' : 'Mostrar contraseña'}
                hitSlop={8}>
                <Icon name={verClave ? 'visibility-off' : 'visibility'} size={22} color={C.tenue} />
              </Pressable>
            </View>
            {error && <Aviso texto={error} tono="peligro" />}
            <Boton titulo="Ingresar" onPress={() => void enviar()} cargando={enviando} grande />
            <Tenue style={s.centroTexto}>Los alumnos entran con su DNI.</Tenue>
            <Boton titulo="Soy alumno y no tengo cuenta" icono="person-add" variante="secundario" onPress={() => router.push('/registro' as never)} />
            <Boton titulo="Olvidé mi contraseña" icono="lock-reset" variante="secundario" onPress={() => router.push('/recuperar' as never)} />
            <Tenue style={s.centroTexto}>Si no podés recuperarla, pedile a tu profe o a administración una provisoria.</Tenue>
          </View>
          {VARIANTE !== 'production' && <Tenue style={s.centroTexto}>Entorno: {VARIANTE}</Tenue>}
          <Text style={s.credito}>desarrollado por Santi Mansilla - 2026</Text>
        </ScrollView>
      </KeyboardAvoidingView>
    </View>
  );
}

const s = StyleSheet.create({
  pantalla: { flex: 1, backgroundColor: C.fondo },
  flex: { flex: 1 },
  scroll: { flexGrow: 1, justifyContent: 'center', paddingHorizontal: E.xl, gap: E.m },
  logo: { width: 160, height: 160, alignSelf: 'center' },
  centroTexto: { textAlign: 'center' },
  form: { gap: E.m, marginTop: E.l },
  input: { backgroundColor: C.superficie, borderRadius: 12, borderWidth: 1, borderColor: C.borde, color: C.texto, fontSize: 17, paddingHorizontal: E.l, minHeight: TOQUE + 8 },
  claveFila: { justifyContent: 'center' },
  claveInput: { paddingRight: TOQUE + 8 },
  ojo: { position: 'absolute', right: 4, height: TOQUE + 8, width: TOQUE, alignItems: 'center', justifyContent: 'center' },
  credito: { color: C.tenue, fontSize: 13, textAlign: 'center', marginTop: E.xl },
});
