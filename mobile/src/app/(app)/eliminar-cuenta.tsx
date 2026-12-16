import { Stack } from 'expo-router';

import { EliminarCuenta } from '@/features/cuenta/EliminarCuenta';

export default function EliminarCuentaPantalla() {
  return (
    <>
      <Stack.Screen options={{ title: 'Eliminar mi cuenta' }} />
      <EliminarCuenta />
    </>
  );
}
