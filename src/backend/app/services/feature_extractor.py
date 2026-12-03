import pandas as pd
import numpy as np
from typing import List
from app.schemas.event_schemas import RawEvent

FEATURE_COLUMNS = [
    "tiempo_inactividad_seg",
    "frecuencia_clicks",
    "velocidad_scroll_px_s",
    "tiempo_permanencia_seg",
    "cambios_pestana"
]

ACTIVE_EVENT_TYPES = {"scroll", "click", "mousemove", "keydown", "touch", "touchstart", "touchmove"}


class FeatureExtractor:
    """
    Transforma lotes de microinteracciones de Moodle (ventana temporal de ~5s)
    en un vector de características matemáticas 5D para el clasificador RandomForest.
    """

    @staticmethod
    def extract_features(
        events: List[RawEvent],
        window_duration_sec: float = 5.0,
        tiempo_permanencia_seccion: float = 15.0
    ) -> pd.DataFrame:
        if not events:
            # Letargo total o ausencia de interacción
            return pd.DataFrame([{
                "tiempo_inactividad_seg": float(window_duration_sec),
                "frecuencia_clicks": 0.0,
                "velocidad_scroll_px_s": 0.0,
                "tiempo_permanencia_seg": float(tiempo_permanencia_seccion),
                "cambios_pestana": 0
            }], columns=FEATURE_COLUMNS)

        # 1. Clics (incluye toques interactivos discretos si aplican)
        click_events = [e for e in events if e.tipo == "click"]
        frecuencia_clicks = float(len(click_events))

        # 2. Pestañas en segundo plano (solo contar transiciones hacia background si vienen etiquetadas)
        tab_events = [
            e for e in events
            if e.tipo in ("cambio_pestana", "visibilitychange")
            and not (e.metadatos and e.metadatos.get("tab_hidden") is False)
        ]
        cambios_pestana = int(len(tab_events))

        # 3. Velocidad de scroll (px/s) — incluye gestos de scroll táctil o teclado si reportan delta_y
        scroll_events = [e for e in events if e.tipo in ("scroll", "touchmove", "keydown")]
        total_scroll_px = 0.0
        for se in scroll_events:
            meta = se.metadatos or {}
            if se.tipo == "scroll":
                delta = abs(float(meta.get("delta_y", meta.get("pixels", meta.get("delta", 20.0)))))
            elif se.tipo == "touchmove":
                delta = abs(float(meta.get("delta_y", 25.0)))
            else:
                # Teclas de navegación (flechas, PageDown, Espacio) equivalen a lectura activa
                delta = abs(float(meta.get("delta_y", 35.0)))
            total_scroll_px += delta
        velocidad_scroll_px_s = float(total_scroll_px / max(window_duration_sec, 1.0))

        # 4. Inactividad (v3: suavizada para evitar falsos positivos en lectura pausada)
        inactividad_events = [e for e in events if e.tipo == "inactividad"]
        if inactividad_events:
            tiempos_inact = [
                float(e.metadatos.get("duracion_seg", 2.0))
                for e in inactividad_events
                if e.metadatos
            ]
            tiempo_inactividad_seg = sum(tiempos_inact) if tiempos_inact else 3.5
        else:
            active_events = [e for e in events if e.tipo in ACTIVE_EVENT_TYPES]
            total_active = len(active_events)
            if total_active >= 8:
                tiempo_inactividad_seg = max(0.1, 0.6 - (total_active * 0.02))
            elif total_active >= 3:
                tiempo_inactividad_seg = max(0.4, 1.5 - (total_active * 0.12))
            elif total_active >= 1:
                # 1-2 eventos reales (ej. scroll suave o flecha abajo) en 5s es lectura
                # pausada normal, no 3.8s de inactividad forzada.
                tiempo_inactividad_seg = 1.9 - (total_active * 0.2)
            else:
                tiempo_inactividad_seg = 3.8

        if cambios_pestana > 0:
            tiempo_inactividad_seg = min(window_duration_sec, tiempo_inactividad_seg + (cambios_pestana * 1.5))

        tiempo_inactividad_seg = float(np.clip(tiempo_inactividad_seg, 0.0, window_duration_sec))
        velocidad_scroll_px_s = float(np.clip(velocidad_scroll_px_s, 0.0, 2000.0))
        tiempo_permanencia_seg = float(np.clip(tiempo_permanencia_seccion, 1.0, 300.0))

        feature_dict = {
            "tiempo_inactividad_seg": round(tiempo_inactividad_seg, 3),
            "frecuencia_clicks": round(frecuencia_clicks, 2),
            "velocidad_scroll_px_s": round(velocidad_scroll_px_s, 2),
            "tiempo_permanencia_seg": round(tiempo_permanencia_seg, 2),
            "cambios_pestana": int(cambios_pestana)
        }

        return pd.DataFrame([feature_dict], columns=FEATURE_COLUMNS)
